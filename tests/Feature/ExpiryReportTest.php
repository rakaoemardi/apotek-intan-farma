<?php

namespace Tests\Feature;

use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpiryReportTest extends TestCase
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
        $this->travelTo(now()->setDate(2026, 12, 17)->startOfDay());
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $medicine = Medicine::create([
            'medicine_code' => 'EXP-REPORT', 'name' => 'Obat laporan kedaluwarsa',
            'purchase_price' => 9999, 'selling_price' => 9999,
        ]);
        $create = fn ($number, $days, $stock = 2) => MedicineBatch::create([
            'medicine_id' => $medicine->id, 'batch_number' => (string) $number,
            'received_date' => now()->subDays(100)->toDateString(),
            'expiry_date' => now()->addDays($days)->toDateString(),
            'initial_quantity' => 2, 'remaining_quantity' => $stock,
            'purchase_price' => 1000, 'selling_price' => 1500,
        ]);
        for ($i = 1; $i <= 21; $i++) {
            $create($i, -1);
        }
        $create(22, 0);
        $create(23, 90);
        $create(24, 91);
        $create(25, -1, 0);
        return $admin;
    }

    public function test_default_filters_and_totals_across_pages(): void
    {
        $this->actingAs($this->fixture());
        $this->get(route('reports.expiry'))->assertOk()
            ->assertDontSee('<th>Batch</th>', false)
            ->assertSee('<th>Kedaluwarsa</th>', false)
            ->assertViewHas('totalBatch', 23)->assertViewHas('totalStok', 46)
            ->assertViewHas('totalModal', 46000.0)
            ->assertViewHas('expiredCount', 21)->assertViewHas('nearCount', 2)
            ->assertViewHas('batches', fn ($p) => $p->perPage() === 20 && $p->count() === 20
                && str_contains($p->url(2), 'status=attention'));

        $this->get(route('reports.expiry', ['status' => 'attention', 'page' => 2]))
            ->assertOk()->assertViewHas('batches', fn ($p) => $p->count() === 3)
            ->assertViewHas('totalModal', 46000.0);
    }

    public function test_status_and_expiry_date_filters(): void
    {
        $this->actingAs($this->fixture());
        foreach (['expired' => 21, 'near' => 2, 'safe' => 1, 'all' => 24] as $status => $count) {
            $this->get(route('reports.expiry', ['status' => $status]))
                ->assertOk()->assertViewHas('totalBatch', $count);
        }
        $this->get(route('reports.expiry', [
            'status' => 'all', 'start_date' => '2026-12-17', 'end_date' => '2026-12-17',
        ]))->assertOk()->assertViewHas('totalBatch', 1)
            ->assertViewHas('nearCount', 1);
    }

    public function test_print_contains_all_filtered_batches_and_does_not_change_stock(): void
    {
        $this->actingAs($this->fixture())->get(route('reports.expiry', [
            'status' => 'attention', 'cetak' => 1,
        ]))->assertOk()->assertViewIs('reports.expiry-print')
            ->assertViewHas('batches', fn ($rows) => $rows->count() === 23)
            ->assertSee('APOTEK INTAN FARMA')
            ->assertDontSee('<th>Batch</th>', false)
            ->assertSee('<th>Kedaluwarsa</th>', false);
        $this->assertDatabaseCount('medicine_batches', 25);
        $this->assertSame(48, (int) MedicineBatch::sum('remaining_quantity'));
    }

    public function test_invalid_date_and_cashier_access_are_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)->from(route('reports.expiry'))
            ->get(route('reports.expiry', ['start_date' => '2026-12-17', 'end_date' => '2026-12-16']))
            ->assertSessionHasErrors('end_date');
        $this->actingAs(User::factory()->create(['role' => 'kasir', 'is_active' => true]))
            ->get(route('reports.expiry'))->assertForbidden();
    }
}
