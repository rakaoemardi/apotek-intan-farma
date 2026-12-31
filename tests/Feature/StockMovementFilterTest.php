<?php

namespace Tests\Feature;

use App\Models\Medicine;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockMovementFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('Run with SQLite :memory: only.');
        }
    }

    private function fixture(): array
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $medicine = Medicine::create([
            'medicine_code' => 'MOV-TEST',
            'name' => 'Obat Uji',
        ]);
        $create = fn ($date, $type = 'in') => StockMovement::create([
            'medicine_id' => $medicine->id,
            'user_id' => $admin->id,
            'movement_type' => $type,
            'quantity' => 1,
            'moved_at' => $date,
        ])->id;

        $before = $create('2026-12-09 23:59:59');
        $within = [$create('2026-12-10 00:00:00')];
        for ($i = 0; $i < 20; $i++) {
            $within[] = $create('2026-12-11 12:00:00', 'out');
        }
        $within[] = $create('2026-12-12 23:59:59');
        $after = $create('2026-12-13 00:00:00');

        return [$admin, $before, $within, $after];
    }

    public function test_date_filter_is_inclusive_and_paginated_by_twenty(): void
    {
        [$admin, $before, $within, $after] = $this->fixture();
        $this->actingAs($admin);

        $filters = ['start_date' => '2026-12-10', 'end_date' => '2026-12-12'];
        $expected = array_reverse($within);

        $this->get(route('stock-movements.index', $filters))
            ->assertOk()
            ->assertSee('Tanggal awal')
            ->assertSee('Tanggal akhir')
            ->assertSee('12/12/2026 23:59')
            ->assertSee('Keluar')
            ->assertViewHas('movements', fn ($paginator) =>
                $paginator->perPage() === 20
                && $paginator->total() === 22
                && $paginator->pluck('id')->all() === array_slice($expected, 0, 20)
                && str_contains($paginator->url(2), 'start_date=2026-12-10')
                && str_contains($paginator->url(2), 'end_date=2026-12-12'));

        $this->get(route('stock-movements.index', $filters + ['page' => 2]))
            ->assertOk()
            ->assertViewHas('movements', fn ($paginator) =>
                $paginator->pluck('id')->all() === array_slice($expected, 20));
        $this->assertDatabaseCount('stock_movements', 24);
    }

    public function test_unfiltered_and_one_sided_date_ranges(): void
    {
        [$admin, $before, $within, $after] = $this->fixture();
        $this->actingAs($admin);

        foreach ([
            [[], 24],
            [['start_date' => '2026-12-12'], 2],
            [['end_date' => '2026-12-10'], 2],
            [['start_date' => '2026-12-11', 'end_date' => '2026-12-11'], 20],
        ] as [$filters, $total]) {
            $this->get(route('stock-movements.index', $filters))
                ->assertOk()
                ->assertViewHas('movements', fn ($paginator) =>
                    $paginator->total() === $total && $paginator->perPage() === 20);
        }
    }

    public function test_invalid_date_ranges_are_rejected(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->from(route('stock-movements.index'))
            ->get(route('stock-movements.index', [
                'start_date' => '2026-12-12',
                'end_date' => '2026-12-10',
            ]))
            ->assertRedirect(route('stock-movements.index'))
            ->assertSessionHasErrors('end_date');

        $this->from(route('stock-movements.index'))
            ->get(route('stock-movements.index', ['start_date' => 'invalid']))
            ->assertSessionHasErrors('start_date');
    }
    public function test_stock_history_shows_the_actual_operator_and_handles_missing_users(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $cashier = User::factory()->create(['role' => 'kasir', 'name' => 'Kasir Riwayat Uji']);
        $former = User::factory()->create(['role' => 'kasir', 'name' => 'Petugas Lama Uji']);
        $medicine = Medicine::create(['medicine_code' => 'OPERATOR-TEST', 'name' => 'Obat Operator Uji']);

        foreach ([
            [$cashier->id, 'out', '2026-12-12 12:00:00', 'Catatan kasir'],
            [$former->id, 'in', '2026-12-11 12:00:00', 'Catatan petugas lama'],
            [null, 'in', '2026-12-10 12:00:00', 'Catatan tanpa petugas'],
        ] as [$user, $type, $date, $notes]) {
            StockMovement::create([
                'medicine_id' => $medicine->id,
                'user_id' => $user,
                'movement_type' => $type,
                'quantity' => 1,
                'notes' => $notes,
                'moved_at' => $date,
            ]);
        }
        $former->delete();

        $this->actingAs($admin)->get(route('stock-movements.index'))
            ->assertOk()
            ->assertSee('Petugas')
            ->assertSeeInOrder([
                'Kasir Riwayat Uji', 'Catatan kasir',
                'Petugas Lama Uji', '(dihapus)', 'Catatan petugas lama',
                'Tidak tercatat', 'Catatan tanpa petugas',
            ]);
        $this->assertDatabaseCount('stock_movements', 3);
    }
}
