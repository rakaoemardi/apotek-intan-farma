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

    public function test_report_uses_all_filtered_invoices_without_fetching_transaction_table(): void
    {
        $this->actingAs($this->fixture());
        $filters = ['start_date' => '2026-12-14', 'end_date' => '2026-12-14'];
        $this->get(route('reports.sales', $filters))->assertOk()
            ->assertViewHas('totalTransaksi', 22)->assertViewHas('totalItem', 44)
            ->assertViewHas('totalPenjualan', 50600.0)
            ->assertViewHas('totalModal', 22000.0)->assertViewHas('labaKotor', 28600.0)
            ->assertSee('Grafik Penjualan')->assertSee('data-sales-metric="transactions"', false)
            ->assertViewHas('chart', [
                'period' => 'hari',
                'points' => [['label' => '14/12', 'date' => '14/12/2026', 'revenue' => 50600.0, 'transactions' => 22, 'cost' => 22000.0, 'profit' => 28600.0]],
            ])
            ->assertSee('Grafik Laba Kotor')->assertSee('Obat Paling Laris')
            ->assertDontSee('Rincian Transaksi')->assertDontSee('class="table table-bordered table-striped align-middle report-table"', false)
            ->assertDontSee('REPORT-0')
            ->assertViewHas('sales', fn ($rows) => $rows === null)
            ->assertViewHas('topMedicines', fn ($top) => count($top) === 1 && $top[0]['quantity'] === 44);
        // An old pagination URL still shows the same full-period analytics.
        $this->get(route('reports.sales', $filters + ['page' => 2]))->assertOk()
            ->assertViewHas('sales', fn ($rows) => $rows === null)
            ->assertViewHas('totalPenjualan', 50600.0)
            ->assertViewHas('chart', fn ($chart) => $chart['points'][0]['transactions'] === 22
                && $chart['points'][0]['revenue'] === 50600.0);
    }

    public function test_print_has_every_invoice_in_selected_period(): void
    {
        $this->actingAs($this->fixture())->get(route('reports.sales', [
            'start_date' => '2026-12-14', 'end_date' => '2026-12-14', 'cetak' => 1,
        ]))->assertOk()->assertViewIs('reports.sales-print')
            ->assertViewHas('sales', fn ($rows) => $rows->count() === 22)
            ->assertViewHas('chart', fn ($chart) => $chart === null)
            ->assertViewHas('topMedicines', [])
            ->assertSee('APOTEK INTAN FARMA')->assertSee('REPORT-0')->assertSee('REPORT-21')
            ->assertSee('class="table table-bordered table-striped align-middle report-table"', false)
            ->assertDontSee('Grafik Penjualan')->assertDontSee('Grafik Laba Kotor')->assertDontSee('Obat Paling Laris')
            ->assertDontSee('REPORT-pending')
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

    public function test_chart_includes_zero_days_and_respects_open_ended_date_filters(): void
    {
        $this->actingAs($this->fixture());
        $this->get(route('reports.sales', ['start_date' => '2026-12-13', 'end_date' => '2026-12-16']))
            ->assertOk()->assertViewHas('chart', [
                'period' => 'hari', 'points' => [
                    ['label' => '13/12', 'date' => '13/12/2026', 'revenue' => 0.0, 'transactions' => 0, 'cost' => 0.0, 'profit' => 0.0],
                    ['label' => '14/12', 'date' => '14/12/2026', 'revenue' => 50600.0, 'transactions' => 22, 'cost' => 22000.0, 'profit' => 28600.0],
                    ['label' => '15/12', 'date' => '15/12/2026', 'revenue' => 2300.0, 'transactions' => 1, 'cost' => 1000.0, 'profit' => 1300.0],
                    ['label' => '16/12', 'date' => '16/12/2026', 'revenue' => 0.0, 'transactions' => 0, 'cost' => 0.0, 'profit' => 0.0],
                ],
            ]);
        $this->get(route('reports.sales', ['start_date' => '', 'end_date' => '2026-12-14']))
            ->assertOk()->assertViewHas('chart', fn ($chart) => count($chart['points']) === 1
                && $chart['points'][0]['transactions'] === 22);
        $this->get(route('reports.sales', ['start_date' => '', 'end_date' => '']))
            ->assertOk()->assertViewHas('chart', fn ($chart) => count($chart['points']) === 2
                && array_sum(array_column($chart['points'], 'transactions')) === 23);
    }

    public function test_chart_adapts_to_months_years_and_bounded_multi_year_buckets(): void
    {
        $this->actingAs($this->fixture());
        $this->get(route('reports.sales', ['start_date' => '2026-11-01', 'end_date' => '2027-01-31']))
            ->assertOk()->assertViewHas('chart', [
                'period' => 'bulan', 'points' => [
                    ['label' => '11/2026', 'date' => '11/2026', 'revenue' => 0.0, 'transactions' => 0, 'cost' => 0.0, 'profit' => 0.0],
                    ['label' => '12/2026', 'date' => '12/2026', 'revenue' => 52900.0, 'transactions' => 23, 'cost' => 23000.0, 'profit' => 29900.0],
                    ['label' => '01/2027', 'date' => '01/2027', 'revenue' => 0.0, 'transactions' => 0, 'cost' => 0.0, 'profit' => 0.0],
                ],
            ]);
        $this->get(route('reports.sales', ['start_date' => '2020-01-01', 'end_date' => '2027-12-31']))
            ->assertOk()->assertViewHas('chart', fn ($chart) => $chart['period'] === 'tahun'
                && count($chart['points']) === 8
                && $chart['points'][6]['transactions'] === 23);
        $this->get(route('reports.sales', ['start_date' => '1900-01-01', 'end_date' => '2099-12-31']))
            ->assertOk()->assertViewHas('chart', fn ($chart) => $chart['period'] === 'kelompok tahun'
                && count($chart['points']) === 40
                && $chart['points'][25]['date'] === '2025–2029'
                && $chart['points'][25]['revenue'] === 52900.0
                && $chart['points'][25]['profit'] === 29900.0
                && array_sum(array_column($chart['points'], 'transactions')) === 23);
    }

    public function test_empty_period_and_negative_legacy_total_are_represented_without_fabrication(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin);
        $this->get(route('reports.sales', ['start_date' => '2026-12-01', 'end_date' => '2026-12-02']))
            ->assertOk()->assertViewHas('chart', ['period' => 'hari', 'points' => []])
            ->assertViewHas('topMedicines', [])
            ->assertSee('Tidak ada transaksi pada periode yang dipilih.')
            ->assertSee('Belum ada obat terjual pada periode ini.');
        Sale::create([
            'invoice_number' => 'NEGATIVE-IMPORT', 'user_id' => $admin->id,
            'sold_at' => '2026-12-01 10:00:00', 'status' => 'selesai',
            'subtotal' => 1000, 'discount' => 2000, 'total' => -1000,
        ]);
        $this->get(route('reports.sales', ['start_date' => '2026-12-01', 'end_date' => '2026-12-02']))
            ->assertOk()->assertViewHas('chart', fn ($chart) =>
                $chart['points'][0]['revenue'] === -1000.0 && $chart['points'][1]['revenue'] === 0.0)
            ->assertSee('data-negative="true"', false);
    }

    public function test_profit_uses_historical_detail_cost_without_multiplying_invoice_revenue_and_ranks_units(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $a = Medicine::create(['medicine_code' => 'A', 'name' => 'Obat A', 'unit' => 'tablet',
            'purchase_price' => 99999, 'selling_price' => 99999, 'is_active' => false]);
        $b = Medicine::create(['medicine_code' => 'B', 'name' => 'Obat B', 'unit' => 'botol']);
        $c = Medicine::create(['medicine_code' => 'C', 'name' => 'Obat C', 'unit' => 'pcs']);
        $make = fn ($number, $date, $status, $subtotal, $discount) => Sale::create([
            'invoice_number' => $number, 'user_id' => $admin->id, 'sold_at' => $date,
            'status' => $status, 'subtotal' => $subtotal, 'discount' => $discount,
            'total' => $subtotal - $discount,
        ]);
        $line = fn ($sale, $medicine, $quantity, $price, $cost) => $sale->details()->create([
            'medicine_id' => $medicine->id, 'quantity' => $quantity, 'unit_price' => $price,
            'cost_price' => $cost, 'discount' => 0, 'line_total' => $quantity * $price,
        ]);
        $sale = $make('MULTI-LINE', '2026-12-01 10:00:00', 'completed', 20000, 2000);
        $line($sale, $a, 2, 2000, 700);
        $line($sale, $a, 3, 2000, 900);
        $line($sale, $b, 5, 2000, 1500);
        $loss = $make('LOSS', '2026-12-02 11:00:00', 'selesai', 1000, 0);
        $line($loss, $c, 1, 1000, 2000);
        foreach ([['PENDING', '2026-12-01', 'pending'], ['OUTSIDE', '2026-11-30', 'selesai'], ['DELETED', '2026-12-01', 'selesai']] as [$number, $date, $status]) {
            $excluded = $make($number, $date, $status, 100000, 0);
            $line($excluded, $c, 100, 1000, 500);
            if ($number === 'DELETED') $excluded->delete();
        }
        $this->actingAs($admin)->get(route('reports.sales', ['start_date' => '2026-12-01', 'end_date' => '2026-12-03']))
            ->assertOk()
            ->assertViewHas('totalTransaksi', 2)->assertViewHas('totalItem', 11)
            ->assertViewHas('totalPenjualan', 19000.0)->assertViewHas('totalModal', 13600.0)
            ->assertViewHas('labaKotor', 5400.0)
            ->assertViewHas('chart', [
                'period' => 'hari', 'points' => [
                    ['label' => '01/12', 'date' => '01/12/2026', 'revenue' => 18000.0, 'transactions' => 1, 'cost' => 11600.0, 'profit' => 6400.0],
                    ['label' => '02/12', 'date' => '02/12/2026', 'revenue' => 1000.0, 'transactions' => 1, 'cost' => 2000.0, 'profit' => -1000.0],
                    ['label' => '03/12', 'date' => '03/12/2026', 'revenue' => 0.0, 'transactions' => 0, 'cost' => 0.0, 'profit' => 0.0],
                ],
            ])
            ->assertViewHas('topMedicines', [
                ['id' => $a->id, 'name' => 'Obat A', 'code' => 'A', 'unit' => 'tablet', 'quantity' => 5],
                ['id' => $b->id, 'name' => 'Obat B', 'code' => 'B', 'unit' => 'botol', 'quantity' => 5],
                ['id' => $c->id, 'name' => 'Obat C', 'code' => 'C', 'unit' => 'pcs', 'quantity' => 1],
            ])
            ->assertSee('data-profit="-1000"', false)->assertSee('data-negative="true"', false)
            ->assertSee('Obat A')->assertSee('Obat B')->assertSee('Obat C');
    }

    public function test_top_medicines_is_limited_to_ten_by_units_not_revenue(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $sale = Sale::create(['invoice_number' => 'TOP-TEN', 'user_id' => $admin->id,
            'sold_at' => '2026-12-01 10:00:00', 'status' => 'selesai', 'subtotal' => 100000,
            'discount' => 0, 'total' => 100000]);
        for ($i = 1; $i <= 12; $i++) {
            $medicine = Medicine::create(['medicine_code' => 'TOP-'.$i, 'name' => 'Obat '.$i]);
            $price = (13 - $i) * 1000;
            $sale->details()->create(['medicine_id' => $medicine->id, 'quantity' => $i,
                'unit_price' => $price, 'cost_price' => 100, 'discount' => 0, 'line_total' => $i * $price]);
        }
        $this->actingAs($admin)->get(route('reports.sales', ['start_date' => '2026-12-01', 'end_date' => '2026-12-01']))
            ->assertOk()->assertViewHas('topMedicines', fn ($top) => count($top) === 10
                && array_column($top, 'quantity') === range(12, 3)
                && $top[0]['code'] === 'TOP-12' && $top[9]['code'] === 'TOP-3');
    }
}
