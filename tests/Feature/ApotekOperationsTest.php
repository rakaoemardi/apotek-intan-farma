<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApotekOperationsTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('Run with a separate in-memory SQLite database only.');
        }
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'is_active' => true]);
    }

    private function medicine(): Medicine
    {
        return Medicine::create([
            'medicine_code' => 'OBAT0001', 'name' => 'Obat Uji', 'unit' => 'Tablet',
            'selling_price' => 5000, 'purchase_price' => 2000, 'minimum_stock' => 15, 'is_active' => true,
            'barcode' => '0012345678905',
        ]);
    }

    private function batch(Medicine $medicine, int $quantity = 10): MedicineBatch
    {
        return MedicineBatch::create([
            'medicine_id' => $medicine->id, 'batch_number' => '1',
            'received_date' => now()->subDay(), 'expiry_date' => now()->addDays(30),
            'initial_quantity' => $quantity, 'remaining_quantity' => $quantity,
            'purchase_price' => 2000, 'selling_price' => 5000,
        ]);
    }

    private function sale(User $user, int $total, int $daysAgo = 0): Sale
    {
        return Sale::create(['invoice_number' => 'TEST-'.Str::uuid(), 'user_id' => $user->id,
            'subtotal' => $total, 'total' => $total, 'status' => 'selesai', 'sold_at' => now()->subDays($daysAgo)]);
    }

    public function test_dashboard_filters_period_and_cashier_scope_and_excludes_deleted_sales(): void
    {
        $admin = $this->admin();
        $cashier = User::factory()->create(['role' => 'kasir', 'is_active' => true]);
        $other = User::factory()->create(['role' => 'kasir', 'is_active' => true]);
        $medicine = $this->medicine();
        $batch = $this->batch($medicine);
        $first = $this->sale($cashier, 5000);
        $first->details()->create(['medicine_id' => $medicine->id, 'medicine_batch_id' => $batch->id,
            'quantity' => 1, 'unit_price' => 5000, 'cost_price' => 2000, 'line_total' => 5000]);
        $this->sale($other, 7000);
        $this->sale($cashier, 3000, 10);
        $this->sale($cashier, 30000)->delete();

        $this->actingAs($admin)->get(route('dashboard', ['days' => 7]))->assertOk()
            ->assertViewHas('revenueToday', 12000.0)
            ->assertViewHas('profitToday', 10000.0)
            ->assertViewHas('revenuePeriod', 12000.0)
            ->assertViewHas('lowStock', 1)
            ->assertSee('Backup database')
            ->assertViewHas('daily', fn ($data) => count($data) === 7);
        $this->actingAs($cashier)->get(route('dashboard', ['days' => 14]))->assertOk()
            ->assertViewHas('revenueToday', 5000.0)
            ->assertViewHas('revenuePeriod', 8000.0)
            ->assertViewHas('daily', fn ($data) => count($data) === 14)
            ->assertDontSee('Laba kotor hari ini')->assertDontSee('Backup database');
    }

    public function test_barcode_is_optional_unique_searchable_and_keeps_leading_zero_and_old_medicine_code(): void
    {
        $admin = $this->admin();
        $medicine = $this->medicine();
        $this->batch($medicine);
        $this->actingAs($admin)->get(route('sales.create'))->assertOk()
            ->assertSee('data-barcode="0012345678905"', false)
            ->assertSee('data-code="OBAT0001"', false)
            ->assertSee('id="scanBarcode"', false);
        $this->get(route('medicines.index', ['search' => '0012345678905']))->assertOk()->assertSee('Obat Uji');
        $input = ['name' => 'Obat Baru', 'unit' => 'Tablet', 'selling_price' => 5000,
            'purchase_price' => 2000, 'minimum_stock' => 1, 'barcode' => '0012345678905'];
        $this->post(route('medicines.store'), $input)->assertSessionHasErrors('barcode');
        $this->post(route('medicines.store'), array_replace($input, ['barcode' => 'OBAT9999']))->assertSessionHasErrors('barcode');
        $this->post(route('medicines.store'), array_replace($input, ['barcode' => '0000123']))->assertRedirect(route('medicines.index'));
        $this->assertDatabaseHas('medicines', ['name' => 'Obat Baru', 'barcode' => '0000123']);
        $this->put(route('medicines.update', $medicine), array_replace($input, ['barcode' => '0000987', 'medicine_code' => 'TIDAK BOLEH']))->assertRedirect();
        $this->assertDatabaseHas('medicines', ['id' => $medicine->id, 'medicine_code' => 'OBAT0001', 'barcode' => '0000987']);
    }

    public function test_opname_changes_stock_and_records_difference_actor_and_audit_atomically(): void
    {
        $admin = $this->admin();
        $batch = $this->batch($this->medicine());
        $this->actingAs($admin);
        $this->get(route('opnames.index'))->assertOk()->assertSee('Jumlah fisik');
        $token = (string) Str::uuid();
        $this->post(route('opnames.store', $batch), ['expected_quantity' => 10,
            'counted_quantity' => 7, 'notes' => 'Hitung fisik', 'request_token' => $token])->assertRedirect(route('opnames.index'));
        $opname = StockOpname::firstOrFail();
        $this->assertSame(-3, $opname->difference);
        $this->assertSame(7, (int) $batch->fresh()->remaining_quantity);
        $this->assertDatabaseHas('stock_movements', ['medicine_batch_id' => $batch->id, 'user_id' => $admin->id,
            'movement_type' => 'out', 'quantity' => 3, 'reference_type' => 'stock_opname', 'reference_id' => $opname->id]);
        $this->assertDatabaseHas('activity_logs', ['user_id' => $admin->id, 'action' => 'opnames.store',
            'target' => 'opname:'.$opname->id.'; stok:'.$batch->id]);

        $this->post(route('opnames.store', $batch), ['expected_quantity' => 7, 'counted_quantity' => 12,
            'notes' => 'Hitung ulang', 'request_token' => (string) Str::uuid()])->assertRedirect();
        $this->assertSame(12, (int) $batch->fresh()->remaining_quantity);
        $this->assertDatabaseHas('stock_movements', ['movement_type' => 'in', 'quantity' => 5]);
        $this->post(route('opnames.store', $batch), ['expected_quantity' => 12, 'counted_quantity' => 12,
            'notes' => 'Sesuai', 'request_token' => (string) Str::uuid()])->assertRedirect();
        $this->assertDatabaseCount('stock_opnames', 3);
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertDatabaseHas('stock_opnames', ['difference' => 0]);
        $this->get(route('opnames.index'))->assertOk()->assertSee('Hitung fisik');
    }

    public function test_stale_duplicate_and_invalid_counts_do_not_change_stock_and_cashier_is_denied(): void
    {
        $admin = $this->admin();
        $cashier = User::factory()->create(['role' => 'kasir', 'is_active' => true]);
        $batch = $this->batch($this->medicine(), 0);
        $payload = ['expected_quantity' => 0, 'counted_quantity' => 5, 'notes' => 'Hitung', 'request_token' => (string) Str::uuid()];
        $this->actingAs($cashier)->get(route('opnames.index'))->assertForbidden();
        $this->post(route('opnames.store', $batch), $payload)->assertForbidden();
        $this->get(route('audit.index'))->assertForbidden();
        $this->actingAs($admin)->post(route('opnames.store', $batch), $payload)->assertRedirect();
        $this->post(route('opnames.store', $batch), array_replace($payload, ['expected_quantity' => 5]))->assertSessionHasErrors('counted_quantity');
        $this->post(route('opnames.store', $batch), array_replace($payload, ['request_token' => (string) Str::uuid()]))->assertSessionHasErrors('counted_quantity');
        $this->post(route('opnames.store', $batch), array_replace($payload, ['expected_quantity' => 5, 'counted_quantity' => -1, 'request_token' => (string) Str::uuid()]))->assertSessionHasErrors('counted_quantity');
        $this->assertSame(5, (int) $batch->fresh()->remaining_quantity);
        $this->assertDatabaseCount('stock_opnames', 1);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertSame(1, ActivityLog::where('action', 'opnames.store')->count());
    }

    public function test_audit_logs_only_successful_mutations_and_excludes_credentials(): void
    {
        $admin = $this->admin();
        $this->post(route('login.authenticate'), ['email' => $admin->email, 'password' => 'incorrect'])->assertSessionHasErrors();
        $this->assertDatabaseCount('activity_logs', 0);
        $this->post(route('login.authenticate'), ['email' => $admin->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'login.authenticate', 'user_id' => $admin->id]);
        $this->post(route('categories.store'), ['name' => 'Kategori Uji'])->assertRedirect();
        $category = Category::where('name', 'Kategori Uji')->firstOrFail();
        $this->post(route('categories.store'), ['name' => 'Kategori Uji'])->assertSessionHasErrors('name');
        $this->assertDatabaseHas('activity_logs', ['action' => 'categories.store', 'target' => 'category:'.$category->id]);
        $this->assertSame(1, ActivityLog::where('action', 'categories.store')->count());
        $this->get(route('audit.index', ['action' => 'categories.store']))->assertOk()->assertSee('Tambah kategori')->assertDontSee('incorrect');
        $this->post(route('logout'))->assertRedirect();
        $this->assertDatabaseHas('activity_logs', ['action' => 'logout', 'user_id' => $admin->id]);
        $this->assertDatabaseCount('activity_logs', 3);
    }

    public function test_existing_pages_remain_available_before_feature_migrations(): void
    {
        $admin = $this->admin();
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('stock_opnames');
        Schema::table('medicines', function ($table) {
            $table->dropUnique(['barcode']);
            $table->dropColumn('barcode');
        });
        $this->actingAs($admin)->get(route('dashboard'))->assertOk();
        $this->get(route('medicines.create'))->assertOk()->assertSee('Barcode produk tersedia setelah migrasi fitur');
        $this->get(route('opnames.index'))->assertOk()->assertSee('Fitur stok opname belum aktif');
        $this->get(route('audit.index'))->assertOk()->assertSee('Audit belum aktif');
        $this->post(route('categories.store'), ['name' => 'Masih berfungsi'])->assertRedirect();
        $this->assertDatabaseHas('categories', ['name' => 'Masih berfungsi']);
        $this->post(route('medicines.store'), ['name' => 'Obat Lama', 'unit' => 'Tablet',
            'selling_price' => 5000, 'purchase_price' => 2000, 'minimum_stock' => 1])->assertRedirect();
        $this->assertDatabaseHas('medicines', ['name' => 'Obat Lama']);
    }
}
