<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserPasswordUpdateTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('Gunakan SQLite :memory: untuk tes ini.');
        }
    }

    private function accounts(): array
    {
        return [
            User::factory()->create(['role' => 'admin', 'is_active' => true]),
            User::factory()->create([
                'role' => 'kasir', 'is_active' => true,
                'password' => Hash::make('PasswordLama123'),
            ]),
        ];
    }

    private function fields(User $user): array
    {
        return [
            'name' => $user->name, 'email' => $user->email,
            'role' => $user->role, 'is_active' => true,
            'phone' => $user->phone, 'user_form' => (string) $user->id,
        ];
    }

    public function test_admin_can_change_password(): void
    {
        [$admin, $user] = $this->accounts();
        $this->actingAs($admin)->from(route('users.index'))
            ->patch(route('users.update', $user), $this->fields($user) + [
                'password' => 'PasswordBaru123',
                'password_confirmation' => 'PasswordBaru123',
            ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('PasswordBaru123', $user->fresh()->password));
        $this->assertFalse(Hash::check('PasswordLama123', $user->fresh()->password));
        $this->assertNotSame('PasswordBaru123', $user->fresh()->password);
    }

    public function test_blank_or_omitted_password_keeps_the_existing_hash(): void
    {
        [$admin, $user] = $this->accounts();
        $original = $user->password;
        foreach ([[], ['password' => '', 'password_confirmation' => '']] as $extra) {
            $this->actingAs($admin)->patch(route('users.update', $user),
                $this->fields($user) + $extra)->assertSessionHasNoErrors();
            $this->assertSame($original, $user->fresh()->password);
        }
    }

    public function test_invalid_password_does_not_change_the_hash(): void
    {
        [$admin, $user] = $this->accounts();
        $original = $user->password;
        foreach ([
            ['password' => 'short', 'password_confirmation' => 'short'],
            ['password' => 'PasswordBaru123', 'password_confirmation' => 'Different123'],
        ] as $extra) {
            $this->actingAs($admin)->from(route('users.index'))
                ->patch(route('users.update', $user), $this->fields($user) + $extra)
                ->assertSessionHasErrors('password');
            $this->assertSame($original, $user->fresh()->password);
        }
    }

    public function test_cashier_cannot_change_other_user_password(): void
    {
        [$admin, $user] = $this->accounts();
        $original = $admin->password;
        $this->actingAs($user)->patch(route('users.update', $admin),
            $this->fields($admin) + [
                'password' => 'PasswordBaru123',
                'password_confirmation' => 'PasswordBaru123',
            ])->assertForbidden();
        $this->assertSame($original, $admin->fresh()->password);
    }
}
