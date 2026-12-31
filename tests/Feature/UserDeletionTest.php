<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserDeletionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->cashier = User::factory()->create([
            'role' => 'kasir', 'is_active' => true,
            'password' => Hash::make('password-test-123'),
            'remember_token' => 'test-remember-token',
        ]);
    }

    public function test_admin_archives_cashier_and_removes_account_from_list(): void
    {
        $this->actingAs($this->admin);
        $this->get(route('users.index'))->assertOk()->assertSee('data-user-delete', false)
            ->assertSee($this->cashier->email);
        $this->delete(route('users.destroy', $this->cashier))
            ->assertRedirect(route('users.index'));

        $this->assertSoftDeleted('users', ['id' => $this->cashier->id, 'deleted_by' => $this->admin->id]);
        $this->assertDatabaseHas('users', [
            'id' => $this->cashier->id, 'is_active' => false, 'remember_token' => null,
        ]);
        $this->assertNull(User::find($this->cashier->id));
        $this->get(route('users.index'))->assertOk()->assertDontSee($this->cashier->email);
        $this->delete(route('users.destroy', $this->cashier))->assertNotFound();
    }

    public function test_admin_cannot_delete_own_account(): void
    {
        $this->actingAs($this->admin)->from(route('users.index'))
            ->delete(route('users.destroy', $this->admin))->assertSessionHasErrors('user');
        $this->assertDatabaseHas('users', ['id' => $this->admin->id, 'deleted_at' => null, 'is_active' => true]);
    }

    public function test_admin_cannot_remove_own_admin_role_or_disable_own_account(): void
    {
        $this->actingAs($this->admin)->from(route('users.index'))
            ->patch(route('users.update', $this->admin), [
                'name' => $this->admin->name, 'email' => $this->admin->email,
                'role' => 'kasir', 'phone' => null, 'is_active' => true,
            ])->assertSessionHasErrors('user');
        $this->patch(route('users.update', $this->admin), [
            'name' => $this->admin->name, 'email' => $this->admin->email,
            'role' => 'admin', 'phone' => null, 'is_active' => false,
        ])->assertSessionHasErrors('user');
        $this->assertDatabaseHas('users', ['id' => $this->admin->id, 'role' => 'admin', 'is_active' => true]);
    }

    public function test_admin_can_delete_another_admin_without_losing_last_active_admin(): void
    {
        $other = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($this->admin)->delete(route('users.destroy', $other))
            ->assertRedirect(route('users.index'));
        $this->assertSoftDeleted('users', ['id' => $other->id]);
        $this->assertSame(1, User::where('role', 'admin')->where('is_active', true)->count());
    }

    public function test_cashier_cannot_delete_any_user(): void
    {
        $this->actingAs($this->cashier)->delete(route('users.destroy', $this->admin))->assertForbidden();
        $this->delete(route('users.destroy', $this->cashier))->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $this->cashier->id, 'deleted_at' => null]);
    }

    public function test_deleted_user_cannot_authenticate_or_be_retrieved_by_session_provider(): void
    {
        $this->actingAs($this->admin)->delete(route('users.destroy', $this->cashier))
            ->assertRedirect(route('users.index'));
        $provider = Auth::guard('web')->getProvider();
        $this->assertNull($provider->retrieveById($this->cashier->id));
        $this->assertNull($provider->retrieveByToken($this->cashier->id, 'test-remember-token'));

        Auth::logout();
        $this->post(route('login.authenticate'), [
            'email' => $this->cashier->email, 'password' => 'password-test-123',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_past_sales_and_stock_movements_keep_deleted_cashier_identity(): void
    {
        $sale = Sale::create([
            'invoice_number' => 'INV-USER-ARCHIVE',
            'user_id' => $this->cashier->id, 'subtotal' => 1000, 'total' => 1000,
            'status' => 'selesai', 'sold_at' => now(),
        ]);
        $category = DB::table('categories')->insertGetId(['name' => 'Kategori arsip']);
        $medicine = DB::table('medicines')->insertGetId([
            'medicine_code' => 'USER-ARC-1', 'category_id' => $category,
            'name' => 'Obat arsip', 'unit' => 'pcs',
            'purchase_price' => 500, 'selling_price' => 1000,
            'minimum_stock' => 1, 'is_active' => true,
        ]);
        $movement = StockMovement::create([
            'medicine_id' => $medicine, 'user_id' => $this->cashier->id,
            'movement_type' => 'out', 'quantity' => 1,
            'reference_type' => 'sale', 'reference_id' => $sale->id,
            'moved_at' => now(),
        ]);

        $this->actingAs($this->admin)->delete(route('users.destroy', $this->cashier))
            ->assertRedirect(route('users.index'));
        $this->assertSame($this->cashier->id, Sale::with('user')->findOrFail($sale->id)->user->id);
        $this->assertSame($this->cashier->id, StockMovement::with('user')->findOrFail($movement->id)->user->id);
        $this->assertDatabaseHas('sales', ['id' => $sale->id, 'user_id' => $this->cashier->id]);
        $this->assertDatabaseHas('stock_movements', ['id' => $movement->id, 'user_id' => $this->cashier->id]);
    }

    public function test_inactive_admin_cannot_manage_users(): void
    {
        $inactive = User::factory()->create(['role' => 'admin', 'is_active' => false]);
        $this->actingAs($inactive)->get(route('users.index'))->assertForbidden();
        $this->delete(route('users.destroy', $this->cashier))->assertForbidden();
    }

    public function test_deleted_email_stays_reserved_for_audit(): void
    {
        $this->actingAs($this->admin)->delete(route('users.destroy', $this->cashier))
            ->assertRedirect(route('users.index'));
        $this->from(route('users.index'))->post(route('users.store'), [
            'name' => 'Pengganti', 'email' => $this->cashier->email,
            'password' => 'password-test-123', 'role' => 'kasir',
        ])->assertSessionHasErrors('email');
    }
}
