<?php

namespace Tests\Feature;

use App\Models\Medicine;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesReportFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('Run with a separate SQLite in-memory database only.');
        }
    }

    private function transaction(User $user, Medicine $medicine, string $invoice, string $date, int $quantity, string $status = 'selesai'): Sale
    {
        $sale = Sale::create([
            'invoice_number' => $invoice, 'user_id' => $user->id, 'sold_at' => $date, 'status' => $status,
            'subtotal' => $quantity * 1000, 'discount' => 0, 'total' => $quantity * 1000,
        ]);
        $sale->details()->create([
            'medicine_id' => $medicine->id, 'quantity' => $quantity, 'unit_price' => 1000,
            'cost_price' => 500, 'discount' => 0, 'line_total' => $quantity * 1000,
        ]);
        return $sale;
    }

    private function fixture(): array
    {
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Admin Uji', 'is_active' => true]);
        $a = User::factory()->create(['role' => 'kasir', 'name' => 'Kasir Alfa', 'is_active' => true]);
        $b = User::factory()->create(['role' => 'kasir', 'name' => 'Kasir Beta', 'is_active' => true]);
        $historical = User::factory()->create(['role' => 'kasir', 'name' => 'Kasir Lama', 'is_active' => false]);
        $changedRole = User::factory()->create(['role' => 'viewer', 'name' => 'Petugas Terdahulu', 'is_active' => true]);
        $noSales = User::factory()->create(['role' => 'viewer', 'name' => 'Viewer', 'is_active' => true]);
        $medA = Medicine::create(['medicine_code' => 'PERIOD-A', 'name' => 'Obat Alfa', 'unit' => 'Tablet']);
        $medB = Medicine::create(['medicine_code' => 'PERIOD-B', 'name' => 'Obat Beta', 'unit' => 'Botol']);

        foreach ([
            ['ALFA-BEFORE-WEEK', '2026-12-27 23:59:59', 1],
            ['ALFA-MONDAY', '2026-12-28 00:00:00', 2],
            ['ALFA-DAY', '2027-01-01 23:59:59', 3],
            ['ALFA-SUNDAY', '2027-01-03 23:59:59', 4],
            ['ALFA-NEXT-WEEK', '2027-01-04 00:00:00', 5],
            ['ALFA-END-MONTH', '2027-01-31 23:59:59', 6],
            ['ALFA-NEXT-MONTH', '2027-02-01 00:00:00', 7],
            ['ALFA-NEXT-YEAR', '2028-01-01 00:00:00', 8],
        ] as [$invoice, $date, $quantity]) {
            $this->transaction($a, $medA, $invoice, $date, $quantity);
        }
        $this->transaction($b, $medB, 'BETA-DAY', '2027-01-01 10:00:00', 10);
        $this->transaction($admin, $medB, 'ADMIN-DAY', '2027-01-01 11:00:00', 1);
        $this->transaction($historical, $medB, 'HISTORICAL-DAY', '2027-01-01 12:00:00', 2);
        $historical->delete();
        $this->transaction($changedRole, $medB, 'CHANGED-ROLE-DAY', '2027-01-01 13:00:00', 3);
        $this->transaction($a, $medA, 'ALFA-PENDING', '2027-01-01 09:00:00', 100, 'pending');
        $this->transaction($a, $medA, 'ALFA-DELETED', '2027-01-01 08:00:00', 200)->delete();
        return [$admin, $a, $b, $historical, $changedRole, $noSales, $medA, $medB];
    }

    public function test_daily_cashier_filter_applies_to_all_analytics_and_print_roundtrip(): void
    {
        [$admin, $a, $b, $historical, $changedRole, $noSales, $medA] = $this->fixture();
        $params = ['period' => 'daily', 'period_date' => '2027-01-01', 'user_id' => $a->id];
        $this->actingAs($admin);
        $response = $this->get(route('reports.sales', $params))->assertOk()
            ->assertViewHas('startDate', '2027-01-01')->assertViewHas('endDate', '2027-01-01')
            ->assertViewHas('totalTransaksi', 1)->assertViewHas('totalItem', 3)
            ->assertViewHas('totalPenjualan', 3000.0)->assertViewHas('totalModal', 1500.0)
            ->assertViewHas('labaKotor', 1500.0)
            ->assertViewHas('chart', [
                'period' => 'hari', 'points' => [
                    ['label' => '01/01', 'date' => '01/01/2027', 'revenue' => 3000.0, 'transactions' => 1, 'cost' => 1500.0, 'profit' => 1500.0],
                ],
            ])
            ->assertViewHas('topMedicines', [
                ['id' => $medA->id, 'name' => 'Obat Alfa', 'code' => 'PERIOD-A', 'unit' => 'Tablet', 'quantity' => 3],
            ])
            ->assertViewHas('cashierLabel', 'Kasir Alfa — Kasir')
            ->assertSee('id="period"', false)->assertSee('id="user_id"', false)
            ->assertSee('Harian')->assertSee('Kasir Alfa')
            ->assertDontSee('BETA-DAY')->assertDontSee('Rincian Transaksi');

        $queryParams = $response->viewData('queryParams');
        $this->assertSame(['period' => 'daily', 'period_date' => '2027-01-01', 'start_date' => '2027-01-01',
            'end_date' => '2027-01-01', 'user_id' => $a->id], $queryParams);
        $response->assertSee(route('reports.sales', $queryParams + ['cetak' => 1]));
        $this->get(route('reports.sales', $queryParams + ['cetak' => 1]))->assertOk()
            ->assertViewIs('reports.sales-print')
            ->assertViewHas('sales', fn ($sales) => $sales->count() === 1 && $sales->first()->user_id === $a->id)
            ->assertViewHas('totalPenjualan', 3000.0)->assertViewHas('labaKotor', 1500.0)
            ->assertSee('Petugas: Kasir Alfa — Kasir')->assertSee('ALFA-DAY')
            ->assertDontSee('BETA-DAY')->assertDontSee('ALFA-SUNDAY')->assertDontSee('ALFA-PENDING')
            ->assertDontSee('ALFA-DELETED')->assertDontSee('Grafik Laba Kotor')
            ->assertSee(route('reports.sales', $queryParams));
        $this->get(route('reports.sales', $queryParams))->assertOk()
            ->assertViewHas('period', 'daily')->assertViewHas('userId', $a->id)
            ->assertViewHas('totalPenjualan', 3000.0);
    }

    public function test_week_month_year_and_all_periods_include_exact_calendar_boundaries(): void
    {
        [$admin, $a] = $this->fixture();
        $this->actingAs($admin);
        foreach ([
            ['weekly', '2027-01-01', '2026-12-28', '2027-01-03', 3, 9000.0, 'hari', 7],
            ['monthly', '2027-01-15', '2027-01-01', '2027-01-31', 4, 18000.0, 'hari', 31],
            ['yearly', '2027-08-12', '2027-01-01', '2027-12-31', 5, 25000.0, 'bulan', 12],
            ['all', '2027-01-01', null, null, 8, 36000.0, 'bulan', 14],
        ] as [$period, $date, $start, $end, $count, $total, $group, $points]) {
            $this->get(route('reports.sales', ['period' => $period, 'period_date' => $date, 'user_id' => $a->id]))
                ->assertOk()
                ->assertViewHas('startDate', fn ($value) => $value === $start)
                ->assertViewHas('endDate', fn ($value) => $value === $end)
                ->assertViewHas('totalTransaksi', $count)->assertViewHas('totalPenjualan', $total)
                ->assertViewHas('totalModal', $total / 2)->assertViewHas('labaKotor', $total / 2)
                ->assertViewHas('chart', fn ($chart) => $chart['period'] === $group
                    && count($chart['points']) === $points
                    && array_sum(array_column($chart['points'], 'revenue')) === $total
                    && array_sum(array_column($chart['points'], 'profit')) === $total / 2);
        }
    }

    public function test_default_custom_all_cashiers_and_historical_operators(): void
    {
        [$admin, $a, $b, $historical, $changedRole, $noSales] = $this->fixture();
        $this->travelTo(\Carbon\Carbon::parse('2027-01-01 09:00:00', 'Asia/Makassar'));
        $this->actingAs($admin)->get(route('reports.sales'))->assertOk()
            ->assertViewHas('period', 'monthly')->assertViewHas('startDate', '2027-01-01')
            ->assertViewHas('endDate', '2027-01-31')
            ->assertViewHas('cashierLabel', 'Semua petugas')
            ->assertViewHas('cashiers', fn ($options) =>
                $options->contains('id', $admin->id) && $options->contains('id', $a->id)
                && $options->contains('id', $b->id) && $options->contains('id', $historical->id)
                && $options->contains('id', $changedRole->id) && !$options->contains('id', $noSales->id));
        $this->get(route('reports.sales', [
            'period' => 'custom', 'start_date' => '2027-01-01', 'end_date' => '2027-01-01',
        ]))->assertOk()->assertViewHas('totalTransaksi', 5)->assertViewHas('totalPenjualan', 19000.0)
            ->assertViewHas('cashierLabel', 'Semua petugas')
            ->assertSee('Kasir Lama — Kasir (dihapus)');
        $this->get(route('reports.sales', [
            'period' => 'daily', 'period_date' => '2027-01-01', 'user_id' => $historical->id, 'cetak' => 1,
        ]))->assertOk()->assertViewHas('totalPenjualan', 2000.0)
            ->assertSee('HISTORICAL-DAY')->assertSee('Petugas: Kasir Lama — Kasir (dihapus)')
            ->assertDontSee('ALFA-DAY');
        $this->get(route('reports.sales', [
            'period' => 'daily', 'period_date' => '2027-01-01', 'user_id' => $changedRole->id,
        ]))->assertOk()->assertViewHas('totalPenjualan', 3000.0)
            ->assertViewHas('cashierLabel', 'Petugas Terdahulu — Petugas lama');
        $this->get(route('reports.sales', [
            'start_date' => '2027-01-01', 'end_date' => '2027-01-01', 'user_id' => $a->id,
        ]))->assertOk()->assertViewHas('period', 'custom')->assertViewHas('totalPenjualan', 3000.0);
    }

    public function test_invalid_filters_reject_and_irrelevant_custom_fields_do_not_override_preset(): void
    {
        [$admin, $a, $b, $historical, $changedRole, $noSales] = $this->fixture();
        $this->actingAs($admin)->from(route('reports.sales'));
        foreach ([
            ['period' => 'nonsense', 'field' => 'period'],
            ['period' => 'weekly', 'period_date' => '2027-02-30', 'field' => 'period_date'],
            ['period' => 'custom', 'start_date' => '2027-02-01', 'end_date' => '2027-01-01', 'field' => 'end_date'],
            ['period' => 'daily', 'user_id' => $noSales->id, 'field' => 'user_id'],
            ['period' => 'daily', 'user_id' => 999999, 'field' => 'user_id'],
        ] as $params) {
            $field = $params['field'];
            unset($params['field']);
            $this->get(route('reports.sales', $params))->assertSessionHasErrors($field);
        }
        $this->get(route('reports.sales', [
            'period' => 'daily', 'period_date' => '2027-01-01', 'user_id' => $a->id,
            'start_date' => '2028-01-01', 'end_date' => '2026-01-01',
        ]))->assertOk()->assertViewHas('startDate', '2027-01-01')
            ->assertViewHas('endDate', '2027-01-01')->assertViewHas('totalPenjualan', 3000.0);
        $this->actingAs($a)->get(route('reports.sales', ['period' => 'daily', 'user_id' => $a->id]))->assertForbidden();
    }
}
