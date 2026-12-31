<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SaleAdminCorrectionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $cashier;
    private Sale $sale;
    private int $medicineId;
    private int $otherMedicineId;
    private int $batchId;
    private int $otherBatchId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->cashier = User::factory()->create(['role' => 'kasir']);

        $category = DB::table('categories')->insertGetId([
            'name' => 'Kategori tes koreksi',
        ]);

        $this->medicineId = $this->makeMedicine($category, 'TES-A');
        $this->otherMedicineId = $this->makeMedicine($category, 'TES-B');
        $this->batchId = $this->makeBatch($this->medicineId, 10, 7, 1500);
        $this->otherBatchId = $this->makeBatch($this->otherMedicineId, 5, 5, 2000);

        $this->sale = Sale::create([
            'invoice_number' => 'INV-TEST-EDIT', 'user_id' => $this->cashier->id,
            'subtotal' => 3000, 'discount' => 0, 'total' => 3000,
            'status' => 'selesai', 'sold_at' => now()->subDay(),
        ]);
        $this->sale->details()->create([
            'medicine_id' => $this->medicineId, 'medicine_batch_id' => $this->batchId,
            'quantity' => 3, 'unit_price' => 1000, 'cost_price' => 500,
            'discount' => 0, 'line_total' => 3000,
        ]);
        $this->sale->refresh();
    }

    private function makeMedicine(int $category, string $code): int
    {
        return DB::table('medicines')->insertGetId([
            'medicine_code' => $code, 'category_id' => $category,
            'name' => 'Obat ' . $code, 'unit' => 'pcs',
            'purchase_price' => 500, 'selling_price' => 1500,
            'minimum_stock' => 1, 'is_active' => true,
        ]);
    }

    private function makeBatch(int $medicine, int $initial, int $remaining, int $price, string $number = '1'): int
    {
        return DB::table('medicine_batches')->insertGetId([
            'medicine_id' => $medicine, 'batch_number' => $number,
            'received_date' => now()->subDays(10)->toDateString(),
            'expiry_date' => now()->addDays(30)->toDateString(),
            'initial_quantity' => $initial, 'remaining_quantity' => $remaining,
            'purchase_price' => 500, 'selling_price' => $price,
        ]);
    }

    private function form(int $revision, int $medicine, int $quantity): array
    {
        return ['revision' => $revision, 'items' => [
            ['medicine_id' => $medicine, 'quantity' => $quantity],
        ]];
    }

    private function stock(int $batch, int $quantity): void
    {
        $this->assertDatabaseHas('medicine_batches', [
            'id' => $batch, 'remaining_quantity' => $quantity,
        ]);
    }

    public function test_admin_can_edit_increase_decrease_and_delete_without_double_return(): void
    {
        $this->actingAs($this->admin);
        $this->get(route('sales.edit', $this->sale))->assertOk()
            ->assertViewHas('initialItems', [
                ['medicine_id' => $this->medicineId, 'quantity' => 3],
            ]);

        $this->put(route('sales.update', $this->sale), $this->form(0, $this->medicineId, 5))
            ->assertRedirect(route('sales.index'));
        $this->stock($this->batchId, 5);
        $this->assertDatabaseHas('sales', [
            'id' => $this->sale->id, 'total' => 6000, 'revision' => 1,
            'user_id' => $this->cashier->id, 'invoice_number' => 'INV-TEST-EDIT',
            'last_edited_by' => $this->admin->id,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'reference_id' => $this->sale->id, 'medicine_batch_id' => $this->batchId,
            'user_id' => $this->admin->id, 'movement_type' => 'out', 'quantity' => 2,
        ]);

        $this->put(route('sales.update', $this->sale), $this->form(1, $this->medicineId, 2))
            ->assertRedirect(route('sales.index'));
        $this->stock($this->batchId, 8);
        $this->assertDatabaseHas('sales', ['id' => $this->sale->id, 'total' => 2000, 'revision' => 2]);

        $this->delete(route('sales.destroy', $this->sale), ['revision' => 2])
            ->assertRedirect(route('sales.index'));
        $this->stock($this->batchId, 10);
        $this->assertSoftDeleted('sales', ['id' => $this->sale->id, 'deleted_by' => $this->admin->id]);
        $this->assertDatabaseHas('sale_details', ['sale_id' => $this->sale->id, 'quantity' => 2]);
        $this->assertDatabaseHas('stock_movements', [
            'reference_id' => $this->sale->id, 'medicine_batch_id' => $this->batchId,
            'user_id' => $this->admin->id, 'movement_type' => 'in', 'quantity' => 2,
        ]);
        $this->delete(route('sales.destroy', $this->sale), ['revision' => 2])->assertNotFound();
        $this->get(route('sales.show', $this->sale))->assertNotFound();
        $this->get(route('sales.receipt', $this->sale))->assertNotFound();
        $this->stock($this->batchId, 10);

        $this->get(route('sales.index'))->assertOk()->assertDontSee('INV-TEST-EDIT');
        $this->assertSame(0, Sale::count());
    }

    public function test_replacing_medicine_restores_original_batch_and_consumes_new_batch(): void
    {
        $this->actingAs($this->admin)
            ->put(route('sales.update', $this->sale), $this->form(0, $this->otherMedicineId, 2))
            ->assertRedirect(route('sales.index'));
        $this->stock($this->batchId, 10);
        $this->stock($this->otherBatchId, 3);
        $this->assertDatabaseMissing('sale_details', ['sale_id' => $this->sale->id, 'medicine_id' => $this->medicineId]);
        $this->assertDatabaseHas('sale_details', [
            'sale_id' => $this->sale->id, 'medicine_batch_id' => $this->otherBatchId,
            'quantity' => 2, 'line_total' => 4000,
        ]);
    }

    public function test_insufficient_stock_rolls_back_reduction_revision_and_movements(): void
    {
        $this->actingAs($this->admin)
            ->from(route('sales.edit', $this->sale))
            ->put(route('sales.update', $this->sale), $this->form(0, $this->otherMedicineId, 6))
            ->assertSessionHasErrors('items');
        $this->stock($this->batchId, 7);
        $this->stock($this->otherBatchId, 5);
        $this->assertDatabaseHas('sales', ['id' => $this->sale->id, 'revision' => 0, 'total' => 3000]);
        $this->assertDatabaseHas('sale_details', ['sale_id' => $this->sale->id, 'quantity' => 3]);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_cashier_cannot_edit_or_delete_even_own_sale(): void
    {
        $this->actingAs($this->cashier);
        $this->get(route('sales.edit', $this->sale))->assertForbidden();
        $this->put(route('sales.update', $this->sale), $this->form(0, $this->medicineId, 4))->assertForbidden();
        $this->delete(route('sales.destroy', $this->sale), ['revision' => 0])->assertForbidden();
        $this->get(route('sales.index'))->assertOk()
            ->assertDontSee(route('sales.edit', $this->sale))
            ->assertDontSee('data-sale-delete', false);
        $this->stock($this->batchId, 7);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_stale_form_cannot_overwrite_newer_revision(): void
    {
        $this->actingAs($this->admin);
        $this->put(route('sales.update', $this->sale), $this->form(0, $this->medicineId, 4))
            ->assertRedirect(route('sales.index'));
        $this->put(route('sales.update', $this->sale), $this->form(0, $this->medicineId, 5))
            ->assertStatus(409);
        $this->delete(route('sales.destroy', $this->sale), ['revision' => 0])->assertStatus(409);
        $this->stock($this->batchId, 6);
    }

    public function test_extra_stock_uses_fefo_on_sale_date_and_not_later_receipts(): void
    {
        $earlierBatch = $this->makeBatch($this->medicineId, 2, 2, 1200, '2');
        DB::table('medicine_batches')->where('id', $earlierBatch)
            ->update(['expiry_date' => now()->addDays(5)->toDateString()]);

        $laterReceipt = $this->makeBatch($this->medicineId, 20, 20, 900, '3');
        DB::table('medicine_batches')->where('id', $laterReceipt)->update([
            'received_date' => now()->toDateString(),
            'expiry_date' => now()->addDays(2)->toDateString(),
        ]);

        $this->actingAs($this->admin)
            ->put(route('sales.update', $this->sale), $this->form(0, $this->medicineId, 6))
            ->assertRedirect(route('sales.index'));
        $this->stock($earlierBatch, 0);
        $this->stock($this->batchId, 6);
        $this->stock($laterReceipt, 20);
    }

    public function test_missing_batch_blocks_delete_without_stock_changes(): void
    {
        $this->sale->details()->update(['medicine_batch_id' => null]);
        $this->actingAs($this->admin)
            ->from(route('sales.index'))
            ->delete(route('sales.destroy', $this->sale), ['revision' => 0])
            ->assertSessionHasErrors('items');
        $this->stock($this->batchId, 7);
        $this->assertDatabaseHas('sales', ['id' => $this->sale->id, 'deleted_at' => null, 'revision' => 0]);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_cashier_list_ignores_another_user_filter(): void
    {
        $other = Sale::create([
            'invoice_number' => 'INV-OTHER', 'user_id' => $this->admin->id, 'status' => 'selesai',
            'sold_at' => now(), 'total' => 1, 'subtotal' => 1,
        ]);
        $this->actingAs($this->cashier)
            ->get(route('sales.index', ['user_id' => $this->admin->id]))
            ->assertOk()->assertSee($this->sale->invoice_number)
            ->assertDontSee($other->invoice_number)->assertDontSee('name="user_id"', false);
        $this->get(route('sales.show', $other))->assertForbidden();
        $this->get(route('sales.receipt', $other))->assertForbidden();
    }
}
