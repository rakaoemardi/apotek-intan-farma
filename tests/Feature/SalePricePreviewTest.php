<?php

namespace Tests\Feature;

use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalePricePreviewTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('Run with a separate SQLite in-memory database only.');
        }
    }

    private function stock(): array
    {
        $medicine = Medicine::create([
            'medicine_code' => 'OBAT0001', 'barcode' => '00012345', 'name' => 'Obat Uji',
            'unit' => 'Tablet', 'purchase_price' => 800, 'selling_price' => 99999,
            'minimum_stock' => 2, 'is_active' => true,
        ]);
        $base = [
            'medicine_id' => $medicine->id, 'received_date' => now()->subDays(10),
            'purchase_price' => 1000,
        ];
        $first = MedicineBatch::create($base + [
            'batch_number' => '1', 'expiry_date' => now()->addDays(5), 'initial_quantity' => 2,
            'remaining_quantity' => 2, 'selling_price' => 3000.25,
        ]);
        $second = MedicineBatch::create($base + [
            'batch_number' => '2', 'expiry_date' => now()->addDays(10), 'initial_quantity' => 3,
            'remaining_quantity' => 3, 'selling_price' => 4500.75,
        ]);
        $expired = MedicineBatch::create($base + [
            'batch_number' => '3', 'expiry_date' => now()->subDay(), 'initial_quantity' => 5,
            'remaining_quantity' => 5, 'selling_price' => 100,
        ]);
        $future = MedicineBatch::create(array_replace($base, [
            'batch_number' => '4', 'received_date' => now()->addDay(), 'expiry_date' => now()->addDays(4),
            'initial_quantity' => 5, 'remaining_quantity' => 5, 'selling_price' => 200,
        ]));
        return [$medicine, $first, $second, $expired, $future];
    }

    private function cashier(): User
    {
        return User::factory()->create(['role' => 'kasir', 'is_active' => true]);
    }

    public function test_preview_matches_sellable_fefo_stock_and_prices_not_master_cost(): void
    {
        [$medicine, $first, $second] = $this->stock();
        $this->actingAs($this->cashier())->get(route('sales.create'))
            ->assertOk()
            ->assertViewHas('priceTiers', fn ($tiers) => $tiers[$medicine->id] === [
                ['quantity' => 2, 'price_cents' => 300025],
                ['quantity' => 3, 'price_cents' => 450075],
            ])
            ->assertViewHas('medicines', fn ($meds) => $meds->first()->available_stock === 5)
            ->assertSee('id="cartTotal"', false)
            ->assertSee('id="cashPreview"', false)
            ->assertSee('id="changePreview"', false)
            ->assertSee('data-price-tiers', false)
            ->assertDontSee('Rp 99.999');
    }

    public function test_correct_quote_and_optional_cash_save_original_sale_without_payment_records(): void
    {
        [$medicine, $first, $second, $expired, $future] = $this->stock();
        $this->actingAs($this->cashier())->post(route('sales.store'), [
            'items' => [['medicine_id' => $medicine->id, 'quantity' => 4]],
            'quoted_total_cents' => 1500200, 'cash_preview' => '20000.00',
        ])->assertRedirect();

        $sale = Sale::firstOrFail();
        $this->assertSame('15002.00', $sale->total);
        $this->assertEquals(0, $sale->paid_amount);
        $this->assertEquals(0, $sale->change_amount);
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(0, (int) $first->fresh()->remaining_quantity);
        $this->assertSame(1, (int) $second->fresh()->remaining_quantity);
        $this->assertSame(5, (int) $expired->fresh()->remaining_quantity);
        $this->assertSame(5, (int) $future->fresh()->remaining_quantity);
        $this->assertDatabaseHas('sale_details', ['sale_id' => $sale->id, 'medicine_batch_id' => $first->id, 'quantity' => 2, 'unit_price' => 3000.25]);
        $this->assertDatabaseHas('sale_details', ['sale_id' => $sale->id, 'medicine_batch_id' => $second->id, 'quantity' => 2, 'unit_price' => 4500.75]);
    }

    public function test_price_change_or_insufficient_cash_rolls_back_sale_and_inventory(): void
    {
        [$medicine, $first, $second] = $this->stock();
        $payload = ['items' => [['medicine_id' => $medicine->id, 'quantity' => 4]], 'quoted_total_cents' => 1500200, 'cash_preview' => '20000'];
        $this->actingAs($this->cashier());
        $first->update(['selling_price' => 5000]);
        $this->post(route('sales.store'), $payload)->assertSessionHasErrors('quoted_total_cents');
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('sale_details', 0);
        $this->assertDatabaseCount('activity_logs', 0);
        $this->assertSame(2, (int) $first->fresh()->remaining_quantity);
        $this->assertSame(3, (int) $second->fresh()->remaining_quantity);

        $this->post(route('sales.store'), array_replace($payload, [
            'quoted_total_cents' => 1900150, 'cash_preview' => '10000',
        ]))->assertSessionHasErrors('cash_preview');
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('sale_details', 0);
        $this->assertSame(2, (int) $first->fresh()->remaining_quantity);
    }

    public function test_exact_cash_and_no_cash_remain_valid(): void
    {
        [$medicine] = $this->stock();
        $this->actingAs($this->cashier());
        $this->post(route('sales.store'), [
            'items' => [['medicine_id' => $medicine->id, 'quantity' => 1]],
            'quoted_total_cents' => 300025, 'cash_preview' => '3000.25',
        ])->assertRedirect();
        $this->post(route('sales.store'), [
            'items' => [['medicine_id' => $medicine->id, 'quantity' => 1]],
            'quoted_total_cents' => 300025,
        ])->assertRedirect();
        $this->assertDatabaseCount('sales', 2);
        $this->assertDatabaseHas('sales', ['total' => 3000.25, 'paid_amount' => 0, 'change_amount' => 0]);
    }
}
