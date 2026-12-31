<?php

namespace Tests\Feature;

use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MedicineBatchSortTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('Use SQLite :memory: for this test.');
        }
    }

    public function test_stock_sorting_and_pagination_parameters(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $ids = [];
        foreach ([
            ['zeta', '2026-12-01', '2029-01-01'],
            ['Alpha', '2026-12-03', '2029-03-01'],
            ['Beta', '2026-12-02', '2029-02-01'],
        ] as $i => [$name, $received, $expiry]) {
            $medicine = Medicine::create([
                'medicine_code' => 'SORT-'.$i, 'name' => $name,
            ]);
            $ids[] = MedicineBatch::create([
                'medicine_id' => $medicine->id, 'batch_number' => '1',
                'received_date' => $received, 'expiry_date' => $expiry,
                'initial_quantity' => 10, 'remaining_quantity' => 10,
                'purchase_price' => 1000, 'selling_price' => 1500,
            ])->id;
        }
        [$a, $b, $c] = $ids;

        foreach ([
            'expiry' => [$a, $c, $b],
            'received_desc' => [$b, $c, $a],
            'received_asc' => [$a, $c, $b],
            'name_asc' => [$b, $c, $a],
            'name_desc' => [$a, $c, $b],
            'invalid' => [$a, $c, $b],
        ] as $sort => $expected) {
            $selected = $sort === 'invalid' ? 'expiry' : $sort;
            $this->actingAs($admin)->get(route('batches.index', ['sort' => $sort]))
                ->assertOk()
                ->assertDontSee('<th>Batch</th>', false)
                ->assertSee('<th>Kedaluwarsa</th>', false)
                ->assertViewHas('sort', $selected)
                ->assertViewHas('batches', fn ($batches) =>
                    $batches->pluck('id')->all() === $expected
                    && str_contains($batches->url(2), 'sort='.$selected));
        }
        $this->actingAs($admin)->get(route('batches.index'))
            ->assertOk()
            ->assertViewHas('sort', 'expiry')
            ->assertViewHas('batches', fn ($batches) => $batches->pluck('id')->all() === [$a, $c, $b])
            ->assertSeeInOrder(['01-01-2029', '01-02-2029', '01-03-2029']);
        $this->actingAs($admin)->get(route('batches.create'))
            ->assertOk()
            ->assertDontSee('Nomor Batch')
            ->assertSee('Tanggal Kedaluwarsa');

        $this->assertDatabaseHas('medicine_batches', ['id' => $a, 'remaining_quantity' => 10]);
        $this->assertDatabaseHas('medicine_batches', ['id' => $b, 'remaining_quantity' => 10]);
        $this->assertDatabaseHas('medicine_batches', ['id' => $c, 'remaining_quantity' => 10]);
    }
}
