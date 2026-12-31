<?php

namespace Tests\Feature;

use App\Models\Medicine;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesReportTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('Gunakan SQLite :memory: untuk tes ini.');
        }
    }

    private function fixture(): User
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $medicine = Medicine::create(['medicine_code' => 'REPORT-1', 'name' => 'Obat laporan',
            'purchase_price' => 9999, 'selling_price' => 9999]);

        $create = function ($index, $date, $status) use ($admin, $medicine) {
            $sale = Sale::create([
                'invoice_number' => 'REPORT-'.$index, 'user_id' => $admin->id,
                'sold_at' => $date, 'status' => $status,
                'subtotal' => 2500, 'discount' => 200, 'total' => 2300,
            ]);
            $sale->details()->create([
                'medicine_id' => $medicine->id, 'quantity' => 2,
                'unit_price' => 1250, 'cost_price' => 500, 'discount' => 0, 'line_total' => 2500,
            ]);
            return $sale;
        };

        for ($i = 0; $i < 22; $i++) {
            $create($i, '2026-12-14 10:00:00', $i === 0 ? 'completed' : 'selesai');
        }
        $create('pending', '2026-12-14 10:00:00', 'pending');
        $create('outside', '2026-12-15 10:00:00', 'selesai');

        // On versions with SoftDeletes, make sure archived transactions never count.
        if (method_exists(Sale::class, 'trashed')) {
            $create('deleted', '2026-12-14 10:00:00', 'selesai')->delete();
        }
        return $admin;
    }

    public function test_report_totals_use_all_filtered_invoices_not_only_current_page(): void
    {
        $this->actingAs($this->fixture());
        $filters = ['start_date' => '2026-12-14', 'end_date' => '2026-12-14'];
        $this->get(route('reports.sales', $filters))->assertOk()
            ->assertViewHas('totalTransaksi', 22)->assertViewHas('totalItem', 44)
            ->assertViewHas('totalPenjualan', 50600.0)
            ->assertViewHas('totalModal', 22000.0)->assertViewHas('labaKotor', 28600.0)
            ->assertViewHas('sales', fn ($p) => $p->perPage() === 20 && $p->count() === 20
                && str_contains($p->url(2), 'start_date=2026-12-14'));
        $this->get(route('reports.sales', $filters + ['page' => 2]))->assertOk()
            ->assertViewHas('sales', fn ($p) => $p->count() === 2)
            ->assertViewHas('totalPenjualan', 50600.0);
    }

    public function test_print_has_every_invoice_in_selected_period(): void
    {
        $this->actingAs($this->fixture())->get(route('reports.sales', [
            'start_date' => '2026-12-14', 'end_date' => '2026-12-14', 'cetak' => 1,
        ]))->assertOk()->assertViewIs('reports.sales-print')
            ->assertViewHas('sales', fn ($rows) => $rows->count() === 22)
            ->assertSee('APOTEK INTAN FARMA')->assertDontSee('REPORT-pending')
            ->assertDontSee('REPORT-outside')->assertDontSee('REPORT-deleted');
    }

    public function test_invalid_date_range_and_cashier_are_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)->from(route('reports.sales'))
            ->get(route('reports.sales', ['start_date' => '2026-12-15', 'end_date' => '2026-12-14']))
            ->assertSessionHasErrors('end_date');
        $this->actingAs(User::factory()->create(['role' => 'kasir', 'is_active' => true]))
            ->get(route('reports.sales'))->assertForbidden();
    }
}
