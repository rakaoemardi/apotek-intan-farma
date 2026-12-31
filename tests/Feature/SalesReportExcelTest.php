<?php

namespace Tests\Feature;

use App\Models\Medicine;
use App\Models\Sale;
use App\Models\User;
use App\Support\SalesReportExcel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SalesReportExcelTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('Run with a separate SQLite in-memory database only.');
        }
    }

    private function sale(User $user, string $invoice, string $date, float $total, string $status = 'selesai'): Sale
    {
        return Sale::create([
            'invoice_number' => $invoice, 'user_id' => $user->id, 'sold_at' => $date,
            'status' => $status, 'subtotal' => $total, 'discount' => 0, 'total' => $total,
        ]);
    }

    private function detail(Sale $sale, Medicine $medicine, int $quantity, float $cost): void
    {
        $sale->details()->create([
            'medicine_id' => $medicine->id, 'quantity' => $quantity, 'unit_price' => 5000,
            'cost_price' => $cost, 'discount' => 0, 'line_total' => $quantity * 5000,
        ]);
    }

    /** Read the ZIP's stored local records without requiring ext-zip in PHP. */
    private function workbook(TestResponse $response): array
    {
        $this->assertInstanceOf(\Symfony\Component\HttpFoundation\BinaryFileResponse::class, $response->baseResponse);
        $file = $response->baseResponse->getFile()->getPathname();
        try {
            $this->assertTrue(is_file($file));
            $data = file_get_contents($file);
            $offset = 0;
            $parts = [];
            while (substr($data, $offset, 4) === "PK\x03\x04") {
                $header = unpack('Vsig/vversion/vflags/vmethod/vtime/vdate/Vcrc/Vcomp/Vsize/vname/vextra', substr($data, $offset, 30));
                $this->assertSame(0, $header['method']);
                $name = substr($data, $offset + 30, $header['name']);
                $start = $offset + 30 + $header['name'] + $header['extra'];
                $content = substr($data, $start, $header['size']);
                $this->assertSame($header['crc'], (int) hexdec(hash('crc32b', $content)));
                $parts[$name] = $content;
                $offset = $start + $header['comp'];
            }
            $this->assertSame("PK\x01\x02", substr($data, $offset, 4));
            $this->assertSame("PK\x05\x06", substr($data, -22, 4));
            foreach (['[Content_Types].xml', '_rels/.rels', 'xl/workbook.xml', 'xl/styles.xml', 'xl/_rels/workbook.xml.rels'] as $name) {
                $this->assertArrayHasKey($name, $parts);
            }
            foreach ($parts as $part) {
                $this->assertNotFalse(simplexml_load_string($part));
            }
            return $parts;
        } finally {
            @unlink($file);
        }
    }

    private function cell(string $sheet, string $ref): array
    {
        $xml = simplexml_load_string($sheet);
        $xml->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $cell = $xml->xpath('//s:c[@r="'.$ref.'"]')[0] ?? null;
        $this->assertNotNull($cell, $ref);
        $type = (string) $cell['t'];
        $style = (string) $cell['s'];
        $children = $cell->children('http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $value = $type === 'inlineStr' ? (string) $children->is->t : (string) $children->v;
        return [$type, $style, $value];
    }

    private function rowCount(string $sheet): int
    {
        $xml = simplexml_load_string($sheet);
        $xml->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        return count($xml->xpath('//s:sheetData/s:row'));
    }

    public function test_excel_uses_same_cashier_and_week_filter_in_every_sheet_with_native_numbers_and_safe_text(): void
    {
        $admin = User::factory()->create(['name' => 'Admin Uji', 'role' => 'admin', 'is_active' => true]);
        $cashier = User::factory()->create(['name' => '=2+2', 'role' => 'kasir', 'is_active' => true]);
        $other = User::factory()->create(['name' => 'Kasir lain', 'role' => 'kasir', 'is_active' => true]);
        $medicine = Medicine::create(['medicine_code' => '000123', 'name' => 'Obat <A & B>', 'unit' => 'tablet']);
        $otherMedicine = Medicine::create(['medicine_code' => 'OTHER', 'name' => 'Obat lain']);
        $first = $this->sale($cashier, '=1+1', '2026-12-28 08:30:00', 12500.25);
        $this->detail($first, $medicine, 1, 1000);
        $this->detail($first, $medicine, 2, 2000);
        $second = $this->sale($cashier, 'INV-02', '2027-01-03 23:59:59', 2499.75);
        $this->detail($second, $medicine, 2, 2000);
        foreach ([
            [$other, 'OTHER-SALE', '2027-01-01 10:00:00', 'selesai'],
            [$cashier, 'OUTSIDE', '2027-01-04 00:00:00', 'selesai'],
            [$cashier, 'PENDING', '2027-01-01 10:00:00', 'pending'],
            [$cashier, 'DELETED', '2027-01-02 10:00:00', 'selesai'],
        ] as [$operator, $invoice, $date, $status]) {
            $sale = $this->sale($operator, $invoice, $date, 100000, $status);
            $this->detail($sale, $otherMedicine, 100, 1000);
            if ($invoice === 'DELETED') {
                $sale->delete();
            }
        }
        $cashier->delete();
        $params = ['period' => 'weekly', 'period_date' => '2027-01-01', 'user_id' => $cashier->id];
        $screen = $this->actingAs($admin)->get(route('reports.sales', $params))->assertOk()
            ->assertViewHas('totalPenjualan', 15000.0)->assertViewHas('labaKotor', 6000.0)
            ->assertSee('Export Excel');
        $canonical = $screen->viewData('queryParams');
        $screen->assertSee(route('reports.sales', $canonical + ['export' => 'xlsx']));

        $response = $this->get(route('reports.sales', $canonical + ['export' => 'xlsx']))
            ->assertOk()
            ->assertDownload('laporan-penjualan-2026-12-28-2027-01-03-petugas-'.$cashier->id.'.xlsx')
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $parts = $this->workbook($response);
        $this->assertStringContainsString('name="Ringkasan"', $parts['xl/workbook.xml']);
        $this->assertStringContainsString('name="Rincian Transaksi"', $parts['xl/workbook.xml']);
        $this->assertStringContainsString('name="Tren Penjualan"', $parts['xl/workbook.xml']);
        $this->assertStringContainsString('name="Obat Terlaris"', $parts['xl/workbook.xml']);
        $summary = $parts['xl/worksheets/sheet1.xml'];
        $detail = $parts['xl/worksheets/sheet2.xml'];
        $trend = $parts['xl/worksheets/sheet3.xml'];
        $rank = $parts['xl/worksheets/sheet4.xml'];
        $this->assertSame(['inlineStr', '', 'Mingguan'], $this->cell($summary, 'B4'));
        $this->assertSame(['inlineStr', '', '2026-12-28'], $this->cell($summary, 'B5'));
        $this->assertSame(['inlineStr', '', '2027-01-03'], $this->cell($summary, 'B6'));
        $this->assertSame(['inlineStr', '', '=2+2 — Kasir (dihapus)'], $this->cell($summary, 'B7'));
        $this->assertSame(['', '3', '2'], $this->cell($summary, 'B9'));
        $this->assertSame(['', '3', '5'], $this->cell($summary, 'B10'));
        $this->assertSame(['', '2', '15000.0'], $this->cell($summary, 'B11'));
        $this->assertSame(['', '2', '9000.0'], $this->cell($summary, 'B12'));
        $this->assertSame(['', '2', '6000.0'], $this->cell($summary, 'B13'));
        $this->assertSame(3, $this->rowCount($detail));
        $this->assertSame(['inlineStr', '', 'INV-02'], $this->cell($detail, 'C2'));
        $this->assertSame(['inlineStr', '', '=1+1'], $this->cell($detail, 'C3'));
        $this->assertSame(['inlineStr', '', '=2+2'], $this->cell($detail, 'D3'));
        $date = $this->cell($detail, 'B3');
        $this->assertSame('', $date[0]);
        $this->assertSame('4', $date[1]);
        $this->assertGreaterThan(46000, (float) $date[2]);
        $this->assertSame(['', '2', '2499.75'], $this->cell($detail, 'F2'));
        $this->assertSame(['', '2', '-1500.25'], $this->cell($detail, 'H2'));
        $this->assertSame(['', '2', '12500.25'], $this->cell($detail, 'F3'));
        $this->assertStringNotContainsString('<f>', $detail);
        $this->assertStringContainsString('<autoFilter ref="A1:H3"/>', $detail);
        $this->assertStringContainsString('state="frozen"', $detail);
        $this->assertSame(8, $this->rowCount($trend));
        $this->assertSame(['', '2', '7500.25'], $this->cell($trend, 'E2'));
        $this->assertSame(['', '2', '-1500.25'], $this->cell($trend, 'E8'));
        $this->assertSame(2, $this->rowCount($rank));
        $this->assertSame(['inlineStr', '', '000123'], $this->cell($rank, 'B2'));
        $this->assertSame(['inlineStr', '', 'Obat <A & B>'], $this->cell($rank, 'C2'));
        $this->assertSame(['', '3', '5'], $this->cell($rank, 'D2'));
        foreach (['OTHER-SALE', 'OUTSIDE', 'PENDING', 'DELETED'] as $invoice) {
            $this->assertStringNotContainsString($invoice, $detail);
        }
        // Exporting is read-only and keeps the existing print model.
        $this->assertDatabaseCount('sales', 6);
        $this->get(route('reports.sales', $canonical + ['cetak' => 1]))->assertOk()
            ->assertViewIs('reports.sales-print')->assertSee('INV-02')->assertDontSee('Export Excel');
    }

    public function test_empty_excel_has_headers_and_zero_summary(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $response = $this->actingAs($admin)->get(route('reports.sales', [
            'period' => 'daily', 'period_date' => '2027-01-01', 'export' => 'xlsx',
        ]))->assertOk();
        $parts = $this->workbook($response);
        $this->assertSame(['', '3', '0'], $this->cell($parts['xl/worksheets/sheet1.xml'], 'B9'));
        for ($i = 2; $i <= 4; $i++) {
            $this->assertSame(1, $this->rowCount($parts['xl/worksheets/sheet'.$i.'.xml']));
        }
    }

    public function test_excel_exports_more_than_print_limit_and_rejects_excess_without_truncation(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin);
        $this->insertInvoices($admin, 1001);
        $params = ['period' => 'daily', 'period_date' => '2027-01-01'];
        $this->get(route('reports.sales', $params + ['cetak' => 1]))->assertStatus(422);
        $response = $this->get(route('reports.sales', $params + ['export' => 'xlsx']))->assertOk();
        $parts = $this->workbook($response);
        $this->assertSame(1002, $this->rowCount($parts['xl/worksheets/sheet2.xml']));
        $this->assertSame(['', '3', '1001'], $this->cell($parts['xl/worksheets/sheet1.xml'], 'B9'));
        $this->insertInvoices($admin, SalesReportExcel::MAX_TRANSACTIONS - 1000, 1001);
        $this->get(route('reports.sales', $params + ['export' => 'xlsx']))->assertStatus(422);
        $this->get(route('reports.sales', $params))->assertOk()
            ->assertDontSee('Export Excel')->assertSee('50.000 transaksi per file Excel');
    }

    private function insertInvoices(User $admin, int $count, int $offset = 0): void
    {
        // Efficient SQLite-only fixture; no actual database is touched.
        DB::statement("WITH RECURSIVE seq(n) AS (SELECT 1 UNION ALL SELECT n+1 FROM seq WHERE n < ?)
            INSERT INTO sales (invoice_number, user_id, sold_at, status, subtotal, discount, total)
            SELECT 'EXPORT-' || (n+?), ?, '2027-01-01 12:00:00', 'selesai', 1000, 0, 1000 FROM seq", [$count, $offset, $admin->id]);
    }

    public function test_export_rejects_non_admin_and_invalid_or_conflicting_modes(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $cashier = User::factory()->create(['role' => 'kasir', 'is_active' => true]);
        $this->actingAs($cashier)->get(route('reports.sales', ['export' => 'xlsx']))->assertForbidden();
        $this->actingAs($admin)->from(route('reports.sales'))
            ->get(route('reports.sales', ['export' => 'other']))->assertSessionHasErrors('export');
        $this->get(route('reports.sales', ['export' => 'xlsx', 'cetak' => 1]))->assertStatus(422);
    }
}
