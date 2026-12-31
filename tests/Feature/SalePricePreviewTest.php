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
        $this->assertSame('20000.00', $sale->paid_amount);
        $this->assertSame('4998.00', $sale->change_amount);
        $this->assertSame(Sale::CASH_RECEIPT_METHOD, $sale->payment_method);
        foreach (['58', '80'] as $paper) {
            $this->get(route('sales.receipt', ['sale' => $sale, 'paper' => $paper]))
                ->assertOk()->assertSeeInOrder(['Total', 'Rp 15.002', 'Uang diterima', 'Rp 20.000', 'Kembalian', 'Rp 4.998']);
        }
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
        $paid = Sale::where('payment_method', Sale::CASH_RECEIPT_METHOD)->firstOrFail();
        $this->assertSame('3000.25', $paid->paid_amount);
        $this->assertSame('0.00', $paid->change_amount);
        $this->get(route('sales.receipt', ['sale' => $paid, 'paper' => '58']))
            ->assertOk()->assertSeeInOrder(['Uang diterima', 'Rp 3.000,25', 'Kembalian', 'Rp 0']);
        $unrecorded = Sale::where('payment_method', 'tunai')->firstOrFail();
        $this->assertFalse($unrecorded->hasReceiptCash());
        $this->assertDatabaseHas('sales', ['id' => $unrecorded->id, 'total' => 3000.25, 'paid_amount' => 0, 'change_amount' => 0]);
        $this->get(route('sales.receipt', ['sale' => $unrecorded, 'paper' => '80']))
            ->assertOk()->assertSeeInOrder(['Uang diterima', '—', 'Kembalian', '—', 'Nominal tunai tidak tercatat.']);
    }

    public function test_admin_can_correct_recorded_cash_sale_and_change_without_stock_inconsistency(): void
    {
        [$medicine, $first, $second] = $this->stock();
        $this->actingAs($this->cashier())->post(route('sales.store'), [
            'items' => [['medicine_id' => $medicine->id, 'quantity' => 3]],
            'cash_preview' => '15000',
        ])->assertRedirect();
        $sale = Sale::firstOrFail();
        $firstLine = $sale->details()->where('medicine_batch_id', $first->id)->firstOrFail();
        $secondLine = $sale->details()->where('medicine_batch_id', $second->id)->firstOrFail();
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)->get(route('sales.edit', $sale))
            ->assertOk()->assertSee('id="cashCorrection"', false);
        $this->get(route('sales.show', $sale))->assertOk()->assertSee('data-item-edit', false);
        $this->put(route('sales.items.update', ['sale' => $sale, 'detail' => $firstLine->id]), [
            'revision' => 0, 'quantity' => 4,
        ])->assertSessionHasErrors('cash_preview');
        $this->assertSame(0, (int) $first->fresh()->remaining_quantity);
        $this->assertSame(2, (int) $second->fresh()->remaining_quantity);
        $this->assertDatabaseHas('sales', [
            'id' => $sale->id, 'revision' => 0, 'total' => 10501.25,
            'paid_amount' => 15000, 'change_amount' => 4498.75,
        ]);
        $this->assertDatabaseCount('stock_movements', 2);

        $this->put(route('sales.items.update', ['sale' => $sale, 'detail' => $firstLine->id]), [
            'revision' => 0, 'quantity' => 1,
        ])->assertRedirect(route('sales.show', $sale));
        $this->assertDatabaseHas('sales', ['id' => $sale->id, 'total' => 7501, 'paid_amount' => 15000, 'change_amount' => 7499, 'revision' => 1]);

        $this->delete(route('sales.items.destroy', ['sale' => $sale, 'detail' => $secondLine->id]), [
            'revision' => 1,
        ])->assertRedirect(route('sales.show', $sale));
        $this->assertDatabaseHas('sales', ['id' => $sale->id, 'total' => 3000.25, 'paid_amount' => 15000, 'change_amount' => 11999.75, 'revision' => 2]);
        $this->assertSame(1, (int) $first->fresh()->remaining_quantity);
        $this->assertSame(3, (int) $second->fresh()->remaining_quantity);

        $this->put(route('sales.update', $sale), [
            'revision' => 2, 'items' => [['medicine_id' => $medicine->id, 'quantity' => 5]],
            'cash_preview' => '25000',
        ])->assertRedirect(route('sales.index'));
        $this->assertDatabaseHas('sales', [
            'id' => $sale->id, 'total' => 19502.75, 'paid_amount' => 25000,
            'change_amount' => 5497.25, 'revision' => 3, 'last_edited_by' => $admin->id,
        ]);
        $this->assertSame(0, (int) $first->fresh()->remaining_quantity);
        $this->assertSame(0, (int) $second->fresh()->remaining_quantity);
        $this->get(route('sales.receipt', ['sale' => $sale, 'paper' => '58']))
            ->assertOk()->assertSeeInOrder(['Uang diterima', 'Rp 25.000', 'Kembalian', 'Rp 5.497,25']);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_legacy_paid_amounts_are_printed_but_not_recalculated_automatically(): void
    {
        [$medicine, $first] = $this->stock();
        $this->actingAs($this->cashier())->post(route('sales.store'), [
            'items' => [['medicine_id' => $medicine->id, 'quantity' => 1]],
            'cash_preview' => '5000',
        ])->assertRedirect();
        $sale = Sale::firstOrFail();
        $sale->update(['payment_method' => 'tunai']);
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]));
        $this->get(route('sales.receipt', ['sale' => $sale, 'paper' => '80']))
            ->assertOk()->assertSeeInOrder(['Uang diterima', 'Rp 5.000', 'Kembalian', 'Rp 1.999,75']);
        $this->put(route('sales.update', $sale), [
            'revision' => 0, 'items' => [['medicine_id' => $medicine->id, 'quantity' => 2]],
            'cash_preview' => '10000',
        ])->assertSessionHasErrors('items');
        $this->assertDatabaseHas('sales', ['id' => $sale->id, 'revision' => 0, 'total' => 3000.25, 'paid_amount' => 5000, 'change_amount' => 1999.75]);
        $this->assertSame(1, (int) $first->fresh()->remaining_quantity);
    }
}
