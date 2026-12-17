from pathlib import Path
from datetime import datetime
import argparse
import shutil

parser = argparse.ArgumentParser()
parser.add_argument("--check", action="store_true")
args = parser.parse_args()

controller = Path("app/Http/Controllers/UserController.php")
view = Path("resources/views/users/index.blade.php")
test = Path("tests/Feature/UserPasswordUpdateTest.php")

def once(s, old, new, label):
    if s.count(old) != 1:
        raise SystemExit(f"Patch dihentikan: {label} tidak cocok. Tidak ada file diubah.")
    return s.replace(old, new, 1)

if not Path("artisan").is_file() or test.exists():
    raise SystemExit("Jalankan dari root Laravel. Jika tes sudah ada, jangan jalankan patch lagi.")

c, v = controller.read_text(), view.read_text()
if r"use Illuminate\Support\Facades\Hash;" not in c:
    raise SystemExit("Import Hash tidak ditemukan. Tidak ada file diubah.")
header = "    public function update(Request $request, User $user)\n    {"
if c.count(header) != 1:
    raise SystemExit("Method update berbeda. Tidak ada file diubah.")
prefix, update = c.split(header, 1)
if "'password' =>" in update.split("]);", 1)[0]:
    raise SystemExit("Validasi password di method update sudah ada. Tidak ada file diubah.")

update = once(update, """            'is_active' => 'required|boolean',
        ]);""", """            'is_active' => 'required|boolean',
            'password' => 'nullable|string|min:8|max:72|confirmed',
        ]);

        if (isset($data['password']) && $data['password'] !== '') {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }""", "validasi update")
c = prefix + header + """
        abort_unless($request->user()?->role === 'admin'
            && $request->user()?->is_active, 403);
""" + update

v = once(v, """                <div class="col-12">
                    <button type="submit" class="btn btn-success">Simpan perubahan</button>
                </div>""", """                <div class="col-md-6">
                    <label for="{{ $editId }}-password" class="form-label">Password baru</label>
                    <input id="{{ $editId }}-password" name="password" type="password"
                           class="form-control" autocomplete="new-password" minlength="8" maxlength="72"
                           aria-describedby="{{ $editId }}-password-help">
                    <small id="{{ $editId }}-password-help" class="form-text">
                        Kosongkan jika tidak ingin mengubah password. Minimal 8 karakter.
                    </small>
                    @if($isEditForm)
                        @error('password')
                            <div class="text-danger small">{{ $message }}</div>
                        @enderror
                    @endif
                </div>
                <div class="col-md-6">
                    <label for="{{ $editId }}-password-confirmation" class="form-label">Konfirmasi password baru</label>
                    <input id="{{ $editId }}-password-confirmation" name="password_confirmation"
                           type="password" class="form-control" autocomplete="new-password"
                           minlength="8" maxlength="72">
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-success">Simpan perubahan</button>
                </div>""", "form edit")

test_code = r"""<?php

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
"""
if args.check:
    print("Pola controller dan form cocok. Tidak ada file diubah.")
    raise SystemExit(0)

backup = Path.home() / "apotek-backups" / ("edit-password-" + datetime.now().strftime("%Y%m%d-%H%M%S-%f"))
for path in (controller, view):
    dest = backup / path
    dest.parent.mkdir(parents=True, exist_ok=True)
    shutil.copy2(path, dest)
controller.write_text(c)
view.write_text(v)
test.parent.mkdir(parents=True, exist_ok=True)
test.write_text(test_code)
print("Fitur edit password dan tes berhasil ditambahkan.")
print("Cadangan:", backup)
