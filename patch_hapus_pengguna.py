#!/usr/bin/env python3
# Patch soft delete pengguna khusus admin. Script ini tidak membuka database.

OLD_CONTROLLER = "<?php\n\nnamespace App\\Http\\Controllers;\n\nuse App\\Models\\User;\nuse Illuminate\\Http\\Request;\nuse Illuminate\\Support\\Facades\\Hash;\n\nclass UserController extends Controller\n{\n    public function index()\n    {\n        $users = User::latest()->paginate(10);\n\n        return view('users.index', compact('users'));\n    }\n\n    public function store(Request $request)\n    {\n        $data = $request->validate([\n            'name' => 'required|string|max:255',\n            'email' => 'required|email|unique:users,email',\n            'password' => 'required|string|min:8',\n            'role' => 'required|in:admin,kasir',\n            'phone' => 'nullable|string|max:20',\n        ]);\n\n        $data['password'] = Hash::make($data['password']);\n        $data['is_active'] = true;\n\n        User::create($data);\n\n        return back()->with('success', 'Pengguna berhasil ditambahkan.');\n    }\n\n    public function update(Request $request, User $user)\n    {\n        $data = $request->validate([\n            'name' => 'required|string|max:255',\n            'email' => 'required|email|unique:users,email,' . $user->id,\n            'role' => 'required|in:admin,kasir',\n            'phone' => 'nullable|string|max:20',\n            'is_active' => 'required|boolean',\n        ]);\n\n        $user->update($data);\n\n        return back()->with('success', 'Pengguna berhasil diperbarui.');\n    }\n}\n"

CONTROLLER = "<?php\n\nnamespace App\\Http\\Controllers;\n\nuse App\\Models\\User;\nuse Illuminate\\Http\\Request;\nuse Illuminate\\Support\\Facades\\DB;\nuse Illuminate\\Support\\Facades\\Hash;\nuse Illuminate\\Validation\\ValidationException;\n\nclass UserController extends Controller\n{\n    public function index()\n    {\n        $this->activeAdminId();\n        $users = User::latest()->paginate(10);\n\n        return view('users.index', compact('users'));\n    }\n\n    public function store(Request $request)\n    {\n        $actorId = $this->activeAdminId();\n\n        $data = $request->validate([\n            'name' => 'required|string|max:255',\n            'email' => 'required|email|unique:users,email',\n            'password' => 'required|string|min:8',\n            'role' => 'required|in:admin,kasir',\n            'phone' => 'nullable|string|max:20',\n        ]);\n\n        $data['password'] = Hash::make($data['password']);\n        $data['is_active'] = true;\n\n        DB::transaction(function () use ($actorId, $data) {\n            $this->lockActiveAdmin($actorId);\n            User::create($data);\n        }, 3);\n\n        return back()->with('success', 'Pengguna berhasil ditambahkan.');\n    }\n\n    public function update(Request $request, User $user)\n    {\n        $actorId = $this->activeAdminId();\n        $data = $request->validate([\n            'name' => 'required|string|max:255',\n            'email' => 'required|email|unique:users,email,' . $user->id,\n            'role' => 'required|in:admin,kasir',\n            'phone' => 'nullable|string|max:20',\n            'is_active' => 'required|boolean',\n        ]);\n\n        DB::transaction(function () use ($actorId, $user, $data) {\n            $this->lockActiveAdmin($actorId);\n            $target = User::query()->lockForUpdate()->findOrFail($user->id);\n\n            // Prevent locking out the currently logged in administrator.\n            if ((int) $target->id === $actorId\n                && ($data['role'] !== 'admin' || !(bool) $data['is_active'])) {\n                throw ValidationException::withMessages([\n                    'user' => 'Anda tidak dapat menurunkan peran atau menonaktifkan akun admin sendiri.',\n                ]);\n            }\n\n            if ($target->role === 'admin' && $target->is_active\n                && ($data['role'] !== 'admin' || !(bool) $data['is_active'])) {\n                $this->ensureAnotherAdmin((int) $target->id);\n            }\n\n            $target->update($data);\n        }, 3);\n\n        return back()->with('success', 'Pengguna berhasil diperbarui.');\n    }\n\n    public function destroy(Request $request, User $user)\n    {\n        $actorId = $this->activeAdminId();\n\n        DB::transaction(function () use ($actorId, $user) {\n            $this->lockActiveAdmin($actorId);\n            $target = User::query()->lockForUpdate()->findOrFail($user->id);\n\n            if ((int) $target->id === $actorId) {\n                throw ValidationException::withMessages([\n                    'user' => 'Anda tidak dapat menghapus akun sendiri.',\n                ]);\n            }\n\n            if ($target->role === 'admin' && $target->is_active) {\n                $this->ensureAnotherAdmin((int) $target->id);\n            }\n\n            // Keep the user ID for past invoices and stock movements.\n            // The SoftDeletes scope excludes the archived account from authentication.\n            $target->forceFill([\n                'is_active' => false,\n                'remember_token' => null,\n                'deleted_by' => $actorId,\n            ])->save();\n\n            $target->delete();\n        }, 3);\n\n        return redirect()->route('users.index')\n            ->with('success', 'Pengguna dihapus dari daftar. Riwayat transaksi dan stok tetap tersimpan.');\n    }\n\n    private function activeAdminId(): int\n    {\n        $actor = auth()->user();\n        abort_unless($actor && $actor->role === 'admin' && $actor->is_active, 403);\n\n        return (int) $actor->id;\n    }\n\n    private function lockActiveAdmin(int $actorId): void\n    {\n        // A guarded write as the first transaction statement serializes account\n        // mutations in SQLite, preventing two admins from deleting each other.\n        // The no-op update does not alter the actor's account data.\n        User::query()->whereKey($actorId)\n            ->where('role', 'admin')->where('is_active', true)\n            ->update(['updated_at' => DB::raw('updated_at')]);\n\n        $active = User::query()->whereKey($actorId)\n            ->where('role', 'admin')->where('is_active', true)\n            ->lockForUpdate()->first();\n\n        abort_unless($active, 403, 'Akun admin tidak lagi aktif.');\n    }\n\n    private function ensureAnotherAdmin(int $targetId): void\n    {\n        if (!User::query()->where('role', 'admin')->where('is_active', true)\n            ->where('id', '!=', $targetId)->exists()) {\n            throw ValidationException::withMessages([\n                'user' => 'Admin aktif terakhir tidak dapat dihapus atau dinonaktifkan.',\n            ]);\n        }\n    }\n}\n"

MIGRATION = "<?php\n\nuse Illuminate\\Database\\Migrations\\Migration;\nuse Illuminate\\Database\\Schema\\Blueprint;\nuse Illuminate\\Support\\Facades\\DB;\nuse Illuminate\\Support\\Facades\\Schema;\n\nreturn new class extends Migration\n{\n    public function up(): void\n    {\n        Schema::table('users', function (Blueprint $table) {\n            $table->softDeletes();\n            $table->unsignedBigInteger('deleted_by')->nullable();\n        });\n    }\n\n    public function down(): void\n    {\n        if (DB::table('users')->whereNotNull('deleted_at')->exists()) {\n            throw new \\RuntimeException('Rollback ditolak karena ada pengguna yang telah dihapus. Gunakan pemulihan data yang terencana.');\n        }\n\n        Schema::table('users', function (Blueprint $table) {\n            $table->dropColumn(['deleted_at', 'deleted_by']);\n        });\n    }\n};\n"

TESTS = "<?php\n\nnamespace Tests\\Feature;\n\nuse App\\Models\\Sale;\nuse App\\Models\\StockMovement;\nuse App\\Models\\User;\nuse Illuminate\\Foundation\\Testing\\RefreshDatabase;\nuse Illuminate\\Support\\Facades\\Auth;\nuse Illuminate\\Support\\Facades\\DB;\nuse Illuminate\\Support\\Facades\\Hash;\nuse Tests\\TestCase;\n\nclass UserDeletionTest extends TestCase\n{\n    use RefreshDatabase;\n\n    private User $admin;\n    private User $cashier;\n\n    protected function setUp(): void\n    {\n        parent::setUp();\n        $this->admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);\n        $this->cashier = User::factory()->create([\n            'role' => 'kasir', 'is_active' => true,\n            'password' => Hash::make('password-test-123'),\n            'remember_token' => 'test-remember-token',\n        ]);\n    }\n\n    public function test_admin_archives_cashier_and_removes_account_from_list(): void\n    {\n        $this->actingAs($this->admin);\n        $this->get(route('users.index'))->assertOk()->assertSee('data-user-delete', false)\n            ->assertSee($this->cashier->email);\n        $this->delete(route('users.destroy', $this->cashier))\n            ->assertRedirect(route('users.index'));\n\n        $this->assertSoftDeleted('users', ['id' => $this->cashier->id, 'deleted_by' => $this->admin->id]);\n        $this->assertDatabaseHas('users', [\n            'id' => $this->cashier->id, 'is_active' => false, 'remember_token' => null,\n        ]);\n        $this->assertNull(User::find($this->cashier->id));\n        $this->get(route('users.index'))->assertOk()->assertDontSee($this->cashier->email);\n        $this->delete(route('users.destroy', $this->cashier))->assertNotFound();\n    }\n\n    public function test_admin_cannot_delete_own_account(): void\n    {\n        $this->actingAs($this->admin)->from(route('users.index'))\n            ->delete(route('users.destroy', $this->admin))->assertSessionHasErrors('user');\n        $this->assertDatabaseHas('users', ['id' => $this->admin->id, 'deleted_at' => null, 'is_active' => true]);\n    }\n\n    public function test_admin_cannot_remove_own_admin_role_or_disable_own_account(): void\n    {\n        $this->actingAs($this->admin)->from(route('users.index'))\n            ->patch(route('users.update', $this->admin), [\n                'name' => $this->admin->name, 'email' => $this->admin->email,\n                'role' => 'kasir', 'phone' => null, 'is_active' => true,\n            ])->assertSessionHasErrors('user');\n        $this->patch(route('users.update', $this->admin), [\n            'name' => $this->admin->name, 'email' => $this->admin->email,\n            'role' => 'admin', 'phone' => null, 'is_active' => false,\n        ])->assertSessionHasErrors('user');\n        $this->assertDatabaseHas('users', ['id' => $this->admin->id, 'role' => 'admin', 'is_active' => true]);\n    }\n\n    public function test_admin_can_delete_another_admin_without_losing_last_active_admin(): void\n    {\n        $other = User::factory()->create(['role' => 'admin', 'is_active' => true]);\n        $this->actingAs($this->admin)->delete(route('users.destroy', $other))\n            ->assertRedirect(route('users.index'));\n        $this->assertSoftDeleted('users', ['id' => $other->id]);\n        $this->assertSame(1, User::where('role', 'admin')->where('is_active', true)->count());\n    }\n\n    public function test_cashier_cannot_delete_any_user(): void\n    {\n        $this->actingAs($this->cashier)->delete(route('users.destroy', $this->admin))->assertForbidden();\n        $this->delete(route('users.destroy', $this->cashier))->assertForbidden();\n        $this->assertDatabaseHas('users', ['id' => $this->cashier->id, 'deleted_at' => null]);\n    }\n\n    public function test_deleted_user_cannot_authenticate_or_be_retrieved_by_session_provider(): void\n    {\n        $this->actingAs($this->admin)->delete(route('users.destroy', $this->cashier))\n            ->assertRedirect(route('users.index'));\n        $provider = Auth::guard('web')->getProvider();\n        $this->assertNull($provider->retrieveById($this->cashier->id));\n        $this->assertNull($provider->retrieveByToken($this->cashier->id, 'test-remember-token'));\n\n        Auth::logout();\n        $this->post(route('login.authenticate'), [\n            'email' => $this->cashier->email, 'password' => 'password-test-123',\n        ])->assertSessionHasErrors('email');\n        $this->assertGuest();\n    }\n\n    public function test_past_sales_and_stock_movements_keep_deleted_cashier_identity(): void\n    {\n        $sale = Sale::create([\n            'invoice_number' => 'INV-USER-ARCHIVE',\n            'user_id' => $this->cashier->id, 'subtotal' => 1000, 'total' => 1000,\n            'status' => 'selesai', 'sold_at' => now(),\n        ]);\n        $category = DB::table('categories')->insertGetId(['name' => 'Kategori arsip']);\n        $medicine = DB::table('medicines')->insertGetId([\n            'medicine_code' => 'USER-ARC-1', 'category_id' => $category,\n            'name' => 'Obat arsip', 'unit' => 'pcs',\n            'purchase_price' => 500, 'selling_price' => 1000,\n            'minimum_stock' => 1, 'is_active' => true,\n        ]);\n        $movement = StockMovement::create([\n            'medicine_id' => $medicine, 'user_id' => $this->cashier->id,\n            'movement_type' => 'out', 'quantity' => 1,\n            'reference_type' => 'sale', 'reference_id' => $sale->id,\n            'moved_at' => now(),\n        ]);\n\n        $this->actingAs($this->admin)->delete(route('users.destroy', $this->cashier))\n            ->assertRedirect(route('users.index'));\n        $this->assertSame($this->cashier->id, Sale::with('user')->findOrFail($sale->id)->user->id);\n        $this->assertSame($this->cashier->id, StockMovement::with('user')->findOrFail($movement->id)->user->id);\n        $this->assertDatabaseHas('sales', ['id' => $sale->id, 'user_id' => $this->cashier->id]);\n        $this->assertDatabaseHas('stock_movements', ['id' => $movement->id, 'user_id' => $this->cashier->id]);\n    }\n\n    public function test_inactive_admin_cannot_manage_users(): void\n    {\n        $inactive = User::factory()->create(['role' => 'admin', 'is_active' => false]);\n        $this->actingAs($inactive)->get(route('users.index'))->assertForbidden();\n        $this->delete(route('users.destroy', $this->cashier))->assertForbidden();\n    }\n\n    public function test_deleted_email_stays_reserved_for_audit(): void\n    {\n        $this->actingAs($this->admin)->delete(route('users.destroy', $this->cashier))\n            ->assertRedirect(route('users.index'));\n        $this->from(route('users.index'))->post(route('users.store'), [\n            'name' => 'Pengganti', 'email' => $this->cashier->email,\n            'password' => 'password-test-123', 'role' => 'kasir',\n        ])->assertSessionHasErrors('email');\n    }\n}\n"

import argparse
import datetime
import re
import shutil
import sys
import tempfile
from pathlib import Path

parser = argparse.ArgumentParser(description="Tambah hapus pengguna khusus admin (soft delete)")
parser.add_argument("--check", action="store_true", help="Periksa kompatibilitas tanpa mengubah file")
args = parser.parse_args()
root = Path.cwd()
changes = {}

def read(name):
    p = root / name
    if not p.is_file():
        raise ValueError(f"File tidak ditemukan: {name}")
    return p.read_text(encoding="utf-8")

def once(s, old, new, name):
    if s.count(old) != 1:
        raise ValueError(f"Pola tidak cocok/tidak unik: {name}: {old[:85]!r}")
    return s.replace(old, new, 1)

def add(name, content):
    if (root / name).exists():
        raise ValueError(f"File sudah ada; tidak ditimpa: {name}")
    changes[name] = content

def prepare():
    if not (root / "artisan").is_file():
        raise ValueError("Jalankan dari root project Laravel.")

    name = "app/Models/User.php"
    s = read(name)
    if "SoftDeletes" in s:
        raise ValueError("User sudah menggunakan SoftDeletes. Patch dihentikan agar tidak duplikat.")
    s = once(s, "use Illuminate\\Database\\Eloquent\\Factories\\HasFactory;",
        "use Illuminate\\Database\\Eloquent\\Factories\\HasFactory;\nuse Illuminate\\Database\\Eloquent\\SoftDeletes;", name)
    s = once(s, "    use HasFactory, Notifiable;", "    use HasFactory, Notifiable, SoftDeletes;", name)
    s = once(s, "            'password' => 'hashed',",
        "            'password' => 'hashed',\n            'is_active' => 'boolean',", name)
    changes[name] = s

    name = "app/Http/Controllers/UserController.php"
    if read(name).strip() != OLD_CONTROLLER.strip():
        raise ValueError("UserController berbeda dari salinan terakhir. Kirim kode terbaru untuk penyesuaian aman.")
    changes[name] = CONTROLLER

    name = "routes/web.php"
    s = read(name)
    old = """        Route::resource('users', UserController::class)
            ->only(['index', 'store', 'update']);"""
    pos = s.find(old)
    admin = s.find("Route::middleware('role:admin')->group")
    cashier = s.find("Route::middleware('role:admin,kasir')->group")
    if not (0 <= admin < pos < cashier):
        raise ValueError("Route pengguna tidak ditemukan dalam grup admin.")
    s = once(s, old, old.replace("'update'", "'update', 'destroy'"), name)
    changes[name] = s

    name = "resources/views/users/index.blade.php"
    s = read(name)
    if "users.destroy" in s:
        raise ValueError("Tampilan hapus pengguna sudah ada.")
    s = once(s, "    <h2 class=\"h4 mb-3\">Daftar pengguna</h2>", """    <h2 class="h4 mb-3">Daftar pengguna</h2>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif""", name)
    s = once(s, """            $role = $isEditForm ? old('role') : $user->role;
            $active = $isEditForm ? old('is_active') : $user->is_active;""", """            $isSelf = (int) auth()->id() === (int) $user->id;
            $role = $isSelf ? $user->role : ($isEditForm ? old('role') : $user->role);
            $active = $isSelf ? $user->is_active : ($isEditForm ? old('is_active') : $user->is_active);""", name)
    s = once(s, '<select id="{{ $editId }}-role" name="role" class="form-select" required>',
        '<select id="{{ $editId }}-role" name="role" class="form-select" required @disabled($isSelf)>', name)
    s = once(s, '<select id="{{ $editId }}-active" name="is_active" class="form-select" required>',
        '<select id="{{ $editId }}-active" name="is_active" class="form-select" required @disabled($isSelf)>', name)
    s = once(s, '<input type="hidden" name="user_form" value="{{ $user->id }}">',
        """<input type="hidden" name="user_form" value="{{ $user->id }}">
                @if($isSelf)
                    <input type="hidden" name="role" value="{{ $user->role }}">
                    <input type="hidden" name="is_active" value="{{ $user->is_active ? 1 : 0 }}">
                @endif""", name)
    s = once(s, """            </form>
        </details>""", """            </form>

            @unless($isSelf)
                <form method="POST" action="{{ route('users.destroy', $user) }}"
                      class="mt-3" data-user-delete
                      onsubmit="return confirm('Hapus pengguna ini? Pengguna tidak dapat login lagi. Riwayat transaksi tetap tersimpan.');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger btn-sm">
                        <i class="bi bi-trash"></i> Hapus pengguna
                    </button>
                </form>
            @else
                <small class="d-block text-muted mt-2">Akun Anda sendiri tidak dapat dihapus, dinonaktifkan, atau diturunkan perannya.</small>
            @endunless
        </details>""", name)
    changes[name] = s

    # Preserve actor identity for old sales/stock movements and any other direct
    # belongsTo(User::class) relations in the local models.
    pattern = re.compile(
        r"(\$this->belongsTo\(\s*(?:\\?App\\Models\\)?User::class(?:\s*,[^;\n]*)?\s*\))(\s*;)"
    )
    for p in sorted((root / "app/Models").rglob("*.php")):
        name = str(p.relative_to(root))
        if name == "app/Models/User.php":
            continue
        s = p.read_text(encoding="utf-8")
        updated, count = pattern.subn(r"\1->withTrashed()\2", s)
        if count:
            changes[name] = updated

    for name in ["app/Models/Sale.php", "app/Models/StockMovement.php"]:
        s = changes.get(name) or read(name)
        if not re.search(r"belongsTo\(\s*(?:\\?App\\Models\\)?User::class[^;]*?\)->withTrashed\(\)", s):
            raise ValueError(f"Relasi petugas tidak cocok; riwayat harus diamankan sebelum patch: {name}")

    # Include archived officers in the historic filters, not in the user list or auth.
    for name in ["app/Http/Controllers/SaleController.php", "app/Http/Controllers/StockMovementController.php"]:
        s = read(name)
        updated = re.sub(r"\bUser::query\(\)", "User::withTrashed()", s)
        updated = re.sub(r"\bUser::all\(", "User::withTrashed()->get(", updated)
        updated = re.sub(r"\bUser::(whereIn|where|select|orderBy|orderByDesc|latest|get)\(", r"User::withTrashed()->\1(", updated)
        if updated != s:
            changes[name] = updated

    add("database/migrations/2026_12_17_100000_add_user_soft_delete_columns.php", MIGRATION)
    add("tests/Feature/UserDeletionTest.php", TESTS)

try:
    prepare()
    print("File yang disiapkan:")
    for name in changes:
        print("  " + name)
    if args.check:
        print("Cek kompatibilitas berhasil. Belum ada file atau database diubah.")
        sys.exit(0)

    backup = Path.home() / "apotek-backups" / ("user-delete-code-" + datetime.datetime.now().strftime("%Y%m%d-%H%M%S-%f"))
    backup.mkdir(parents=True)
    originals = [name for name in changes if (root / name).exists()]
    for name in originals:
        dest = backup / name
        dest.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(root / name, dest)

    written = []
    temporary = None
    try:
        for name, content in changes.items():
            path = root / name
            path.parent.mkdir(parents=True, exist_ok=True)
            with tempfile.NamedTemporaryFile(mode="w", encoding="utf-8", dir=path.parent, delete=False) as tmp:
                tmp.write(content)
                temporary = Path(tmp.name)
            temporary.chmod(path.stat().st_mode & 0o777 if path.exists() else 0o644)
            temporary.replace(path)
            temporary = None
            written.append(name)
    except Exception:
        if temporary is not None:
            temporary.unlink(missing_ok=True)
        for name in reversed(written):
            if name in originals:
                shutil.copy2(backup / name, root / name)
            else:
                (root / name).unlink(missing_ok=True)
        raise
    print("Patch kode berhasil. Backup kode asli:", backup)
    print("Database belum berubah. WAJIB jalankan migrasi baru users sebelum membuka aplikasi.")
except (ValueError, OSError) as exc:
    print("Patch dihentikan:", exc, file=sys.stderr)
    sys.exit(1)
