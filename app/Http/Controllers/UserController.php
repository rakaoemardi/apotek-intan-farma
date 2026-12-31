<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index()
    {
        $this->activeAdminId();
        $users = User::latest()->paginate(10);

        return view('users.index', compact('users'));
    }

    public function store(Request $request)
    {
        $actorId = $this->activeAdminId();

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8',
            'role' => 'required|in:admin,kasir',
            'phone' => 'nullable|string|max:20',
        ]);

        $data['password'] = Hash::make($data['password']);
        $data['is_active'] = true;

        $created = DB::transaction(function () use ($actorId, $data) {
            $this->lockActiveAdmin($actorId);
            return User::create($data);
        }, 3);
        $request->attributes->set('audit_target', 'user:'.$created->id);

        return back()->with('success', 'Pengguna berhasil ditambahkan.');
    }

    public function update(Request $request, User $user)
    {
        abort_unless($request->user()?->role === 'admin'
            && $request->user()?->is_active, 403);

        $actorId = $this->activeAdminId();
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . $user->id,
            'role' => 'required|in:admin,kasir',
            'phone' => 'nullable|string|max:20',
            'is_active' => 'required|boolean',
            'password' => 'nullable|string|min:8|max:72|confirmed',
        ]);

        if (isset($data['password']) && $data['password'] !== '') {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }

        DB::transaction(function () use ($actorId, $user, $data) {
            $this->lockActiveAdmin($actorId);
            $target = User::query()->lockForUpdate()->findOrFail($user->id);

            // Prevent locking out the currently logged in administrator.
            if ((int) $target->id === $actorId
                && ($data['role'] !== 'admin' || !(bool) $data['is_active'])) {
                throw ValidationException::withMessages([
                    'user' => 'Anda tidak dapat menurunkan peran atau menonaktifkan akun admin sendiri.',
                ]);
            }

            if ($target->role === 'admin' && $target->is_active
                && ($data['role'] !== 'admin' || !(bool) $data['is_active'])) {
                $this->ensureAnotherAdmin((int) $target->id);
            }

            $target->update($data);
        }, 3);

        return back()->with('success', 'Pengguna berhasil diperbarui.');
    }

    public function destroy(Request $request, User $user)
    {
        $actorId = $this->activeAdminId();

        DB::transaction(function () use ($actorId, $user) {
            $this->lockActiveAdmin($actorId);
            $target = User::query()->lockForUpdate()->findOrFail($user->id);

            if ((int) $target->id === $actorId) {
                throw ValidationException::withMessages([
                    'user' => 'Anda tidak dapat menghapus akun sendiri.',
                ]);
            }

            if ($target->role === 'admin' && $target->is_active) {
                $this->ensureAnotherAdmin((int) $target->id);
            }

            // Keep the user ID for past invoices and stock movements.
            // The SoftDeletes scope excludes the archived account from authentication.
            $target->forceFill([
                'is_active' => false,
                'remember_token' => null,
                'deleted_by' => $actorId,
            ])->save();

            $target->delete();
        }, 3);

        return redirect()->route('users.index')
            ->with('success', 'Pengguna dihapus dari daftar. Riwayat transaksi dan stok tetap tersimpan.');
    }

    private function activeAdminId(): int
    {
        $actor = auth()->user();
        abort_unless($actor && $actor->role === 'admin' && $actor->is_active, 403);

        return (int) $actor->id;
    }

    private function lockActiveAdmin(int $actorId): void
    {
        // A guarded write as the first transaction statement serializes account
        // mutations in SQLite, preventing two admins from deleting each other.
        // The no-op update does not alter the actor's account data.
        User::query()->whereKey($actorId)
            ->where('role', 'admin')->where('is_active', true)
            ->update(['updated_at' => DB::raw('updated_at')]);

        $active = User::query()->whereKey($actorId)
            ->where('role', 'admin')->where('is_active', true)
            ->lockForUpdate()->first();

        abort_unless($active, 403, 'Akun admin tidak lagi aktif.');
    }

    private function ensureAnotherAdmin(int $targetId): void
    {
        if (!User::query()->where('role', 'admin')->where('is_active', true)
            ->where('id', '!=', $targetId)->exists()) {
            throw ValidationException::withMessages([
                'user' => 'Admin aktif terakhir tidak dapat dihapus atau dinonaktifkan.',
            ]);
        }
    }
}
