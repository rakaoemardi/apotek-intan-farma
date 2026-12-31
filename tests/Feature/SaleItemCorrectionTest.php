<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SaleItemCorrectionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $cashier;
    private Sale $sale;
    private int $medicine;
    private int $batchA;
    private int $batchB;
    private int $lineA;
    private int $lineB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->cashier = User::factory()->create(['role' => 'kasir']);
        $category = DB::table('categories')->insertGetId(['name' => 'Kategori tes item']);
        $this->medicine = DB::table('medicines')->insertGetId([
            'medicine_code' => 'ITEM-1', 'category_id' => $category,
            'name' => 'Obat tes item', 'unit' => 'pcs',
            'purchase_price' => 500, 'selling_price' => 1000,
            'minimum_stock' => 1, 'is_active' => true,
        ]);
        // Same drug has two original sale rows in different batches.
        $this->batchA = $this->batch('1', 10, 6, 1000, 10);
        $this->batchB = $this->batch('2', 8, 5, 1500, 20);
        $this->sale = Sale::create([
            'invoice_number' => 'INV-ITEM-TEST', 'user_id' => $this->cashier->id,
            'subtotal' => 8500, 'discount' => 0, 'total' => 8500,
            'status' => 'selesai', 'sold_at' => now()->subDay(),
            'notes' => 'Catatan asli',
        ]);
        $this->lineA = $this->line($this->sale, $this->batchA, 4, 1000);
        $this->lineB = $this->line($this->sale, $this->batchB, 3, 1500);
        $this->sale->refresh();
    }

    private function batch(string $number, int $initial, int $remaining, int $price, int $expiry): int
    {
        return DB::table('medicine_batches')->insertGetId([
            'medicine_id' => $this->medicine, 'batch_number' => $number,
            'received_date' => now()->subDays(10)->toDateString(),
            'expiry_date' => now()->addDays($expiry)->toDateString(),
            'initial_quantity' => $initial, 'remaining_quantity' => $remaining,
            'purchase_price' => 500, 'selling_price' => $price,
        ]);
    }

    private function line(Sale $sale, int $batch, int $quantity, int $price): int
    {
        return $sale->details()->create([
            'medicine_id' => $this->medicine, 'medicine_batch_id' => $batch,
            'quantity' => $quantity, 'unit_price' => $price, 'cost_price' => 500,
            'discount' => 0, 'line_total' => $quantity * $price,
        ])->id;
    }

    private function url(string $name, int $detail, ?Sale $sale = null): string
    {
        return route($name, ['sale' => $sale ?? $this->sale, 'detail' => $detail]);
    }

    private function stock(int $a, int $b): void
    {
        $this->assertDatabaseHas('medicine_batches', ['id' => $this->batchA, 'remaining_quantity' => $a]);
        $this->assertDatabaseHas('medicine_batches', ['id' => $this->batchB, 'remaining_quantity' => $b]);
    }

    public function test_admin_reduces_exact_row_and_retains_other_batch(): void
    {
        $this->actingAs($this->admin);
        $this->get(route('sales.show', $this->sale))->assertOk()
            ->assertSee('data-item-edit', false)->assertSee('data-item-delete', false)
            ->assertDontSee('<th>Batch</th>', false)
            ->assertSee('<th>Kedaluwarsa</th>', false);

        $this->put($this->url('sales.items.update', $this->lineA), ['revision' => 0, 'quantity' => 2])
            ->assertRedirect(route('sales.show', $this->sale));
        $this->stock(8, 5);
        $this->assertDatabaseHas('sale_details', ['id' => $this->lineA, 'quantity' => 2, 'line_total' => 2000]);
        $this->assertDatabaseHas('sale_details', ['id' => $this->lineB, 'quantity' => 3, 'line_total' => 4500]);
        $this->assertDatabaseHas('sales', [
            'id' => $this->sale->id, 'revision' => 1, 'subtotal' => 6500, 'total' => 6500,
            'notes' => 'Catatan asli', 'user_id' => $this->cashier->id, 'last_edited_by' => $this->admin->id,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'reference_id' => $this->sale->id, 'medicine_batch_id' => $this->batchA,
            'user_id' => $this->admin->id, 'movement_type' => 'in', 'quantity' => 2,
        ]);
        $this->get(route('sales.show', $this->sale))->assertOk();
        $this->get(route('sales.receipt', ['sale' => $this->sale, 'paper' => '58']))->assertOk();
    }

    public function test_increase_applies_fefo_and_creates_extra_row_if_batch_differs(): void
    {
        $late = $this->batch('3', 20, 20, 900, 5);
        DB::table('medicine_batches')->where('id', $late)->update(['received_date' => now()->toDateString()]);
        // +7: first 6 from A, then 1 from B. Late receipt is excluded.
        $this->actingAs($this->admin)->put(
            $this->url('sales.items.update', $this->lineA), ['revision' => 0, 'quantity' => 11]
        )->assertRedirect(route('sales.show', $this->sale));
        $this->stock(0, 4);
        $this->assertDatabaseHas('medicine_batches', ['id' => $late, 'remaining_quantity' => 20]);
        $this->assertDatabaseHas('sale_details', ['id' => $this->lineA, 'quantity' => 10, 'line_total' => 10000]);
        $this->assertDatabaseHas('sale_details', ['id' => $this->lineB, 'quantity' => 3, 'line_total' => 4500]);
        $this->assertDatabaseHas('sale_details', [
            'sale_id' => $this->sale->id, 'medicine_batch_id' => $this->batchB, 'quantity' => 1, 'line_total' => 1500,
        ]);
        $this->assertDatabaseHas('sales', ['id' => $this->sale->id, 'total' => 16000, 'revision' => 1]);
    }

    public function test_increase_with_new_batch_price_keeps_historical_price(): void
    {
        DB::table('medicine_batches')->where('id', $this->batchA)->update(['selling_price' => 1200]);
        $this->actingAs($this->admin)->put(
            $this->url('sales.items.update', $this->lineA), ['revision' => 0, 'quantity' => 5]
        )->assertRedirect(route('sales.show', $this->sale));
        $this->stock(5, 5);
        $this->assertDatabaseHas('sale_details', ['id' => $this->lineA, 'quantity' => 4, 'unit_price' => 1000]);
        $this->assertDatabaseHas('sale_details', [
            'sale_id' => $this->sale->id, 'medicine_batch_id' => $this->batchA, 'quantity' => 1, 'unit_price' => 1200,
        ]);
        $this->assertDatabaseHas('sales', ['id' => $this->sale->id, 'total' => 9700]);
    }

    public function test_insufficient_stock_rolls_back_everything(): void
    {
        $this->actingAs($this->admin)->from(route('sales.show', $this->sale))
            ->put($this->url('sales.items.update', $this->lineA), ['revision' => 0, 'quantity' => 100])
            ->assertSessionHasErrors('items');
        $this->stock(6, 5);
        $this->assertDatabaseHas('sale_details', ['id' => $this->lineA, 'quantity' => 4]);
        $this->assertDatabaseHas('sales', ['id' => $this->sale->id, 'revision' => 0, 'total' => 8500]);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_delete_one_row_and_reject_last_item_and_repeated_delete(): void
    {
        $this->actingAs($this->admin);
        $this->delete($this->url('sales.items.destroy', $this->lineA), ['revision' => 0])
            ->assertRedirect(route('sales.show', $this->sale));
        $this->stock(10, 5);
        $this->assertDatabaseMissing('sale_details', ['id' => $this->lineA]);
        $this->assertDatabaseHas('sale_details', ['id' => $this->lineB, 'quantity' => 3]);
        $this->assertDatabaseHas('sales', ['id' => $this->sale->id, 'total' => 4500, 'revision' => 1, 'deleted_at' => null]);
        $this->delete($this->url('sales.items.destroy', $this->lineA), ['revision' => 1])->assertNotFound();
        $this->from(route('sales.show', $this->sale))
            ->delete($this->url('sales.items.destroy', $this->lineB), ['revision' => 1])
            ->assertSessionHasErrors('items');
        $this->stock(10, 5);
        $this->assertDatabaseHas('sales', ['id' => $this->sale->id, 'revision' => 1]);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_cashier_cannot_edit_or_delete_own_item(): void
    {
        $this->actingAs($this->cashier);
        $this->get(route('sales.show', $this->sale))->assertOk()
            ->assertDontSee('data-item-edit', false)->assertDontSee('data-item-delete', false);
        $this->put($this->url('sales.items.update', $this->lineA), ['revision' => 0, 'quantity' => 2])->assertForbidden();
        $this->delete($this->url('sales.items.destroy', $this->lineA), ['revision' => 0])->assertForbidden();
        $this->stock(6, 5);
    }

    public function test_another_sale_cannot_be_used_with_item_id(): void
    {
        $other = Sale::create([
            'invoice_number' => 'INV-ITEM-OTHER', 'user_id' => $this->cashier->id,
            'subtotal' => 1000, 'total' => 1000, 'status' => 'selesai', 'sold_at' => now(),
        ]);
        $otherLine = $this->line($other, $this->batchA, 1, 1000);
        $this->actingAs($this->admin);
        $this->put($this->url('sales.items.update', $otherLine), ['revision' => 0, 'quantity' => 2])->assertNotFound();
        $this->delete($this->url('sales.items.destroy', $otherLine), ['revision' => 0])->assertNotFound();
        $this->assertDatabaseHas('sales', ['id' => $this->sale->id, 'revision' => 0, 'total' => 8500]);
        $this->stock(6, 5);
    }

    public function test_stale_form_is_rejected_after_previous_item_edit(): void
    {
        $this->actingAs($this->admin);
        $this->put($this->url('sales.items.update', $this->lineA), ['revision' => 0, 'quantity' => 2])
            ->assertRedirect(route('sales.show', $this->sale));
        $this->delete($this->url('sales.items.destroy', $this->lineB), ['revision' => 0])->assertStatus(409);
        $this->stock(8, 5);
        $this->assertDatabaseHas('sales', ['id' => $this->sale->id, 'revision' => 1, 'total' => 6500]);
    }
}
