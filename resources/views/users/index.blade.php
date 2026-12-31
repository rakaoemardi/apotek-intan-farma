@extends('layouts.app')

@section('title', 'Pengguna')

@section('content')
<div class="content-card mb-4">
    <h1 class="h4 mb-3">Tambah pengguna</h1>

    @php
        $isCreateForm = old('user_form', 'create') === 'create';
    @endphp
    <form method="POST" action="{{ route('users.store') }}" class="row g-3">
        @csrf
        <input type="hidden" name="user_form" value="create">

        <div class="col-md-6">
            <label for="create-name" class="form-label">Nama</label>
            <input id="create-name" name="name" class="form-control" required maxlength="255"
                   value="{{ $isCreateForm ? old('name') : '' }}">
        </div>
        <div class="col-md-6">
            <label for="create-email" class="form-label">Email</label>
            <input id="create-email" name="email" type="email" class="form-control" required maxlength="255"
                   value="{{ $isCreateForm ? old('email') : '' }}">
        </div>
        <div class="col-md-4">
            <label for="create-password" class="form-label">Kata sandi</label>
            <input id="create-password" name="password" type="password" class="form-control"
                   autocomplete="new-password" minlength="8" required>
        </div>
        <div class="col-md-4">
            <label for="create-role" class="form-label">Peran</label>
            <select id="create-role" name="role" class="form-select" required>
                <option value="kasir" @selected($isCreateForm && old('role') === 'kasir')>Kasir</option>
                <option value="admin" @selected($isCreateForm && old('role') === 'admin')>Admin</option>
            </select>
        </div>
        <div class="col-md-4">
            <label for="create-phone" class="form-label">Telepon</label>
            <input id="create-phone" name="phone" type="tel" class="form-control" maxlength="20"
                   value="{{ $isCreateForm ? old('phone') : '' }}">
        </div>
        <div class="col-12">
            <button type="submit" class="btn btn-success">Tambah pengguna</button>
        </div>
    </form>
</div>

<div class="content-card">
    <h2 class="h4 mb-3">Daftar pengguna</h2>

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
    @endif

    @foreach($users as $user)
        @php
            $editId = 'edit-'.$user->id;
            $isEditForm = old('user_form') === (string) $user->id;
            $isSelf = (int) auth()->id() === (int) $user->id;
            $role = $isSelf ? $user->role : ($isEditForm ? old('role') : $user->role);
            $active = $isSelf ? $user->is_active : ($isEditForm ? old('is_active') : $user->is_active);
        @endphp
        <details class="border rounded p-3 mb-2" @if($isEditForm) open @endif>
            <summary>
                <strong>{{ $user->name }}</strong>
                <span class="text-muted">{{ $user->email }}</span>
                <span class="ms-2">{{ ucfirst($user->role) }}</span>
                <span class="ms-2">{{ $user->is_active ? 'Aktif' : 'Nonaktif' }}</span>
            </summary>

            <form method="POST" action="{{ route('users.update', $user) }}" class="row g-3 mt-1">
                @csrf
                @method('PATCH')
                <input type="hidden" name="user_form" value="{{ $user->id }}">
                @if($isSelf)
                    <input type="hidden" name="role" value="{{ $user->role }}">
                    <input type="hidden" name="is_active" value="{{ $user->is_active ? 1 : 0 }}">
                @endif

                <div class="col-md-6">
                    <label for="{{ $editId }}-name" class="form-label">Nama</label>
                    <input id="{{ $editId }}-name" name="name" class="form-control" required maxlength="255"
                           value="{{ $isEditForm ? old('name') : $user->name }}">
                </div>
                <div class="col-md-6">
                    <label for="{{ $editId }}-email" class="form-label">Email</label>
                    <input id="{{ $editId }}-email" name="email" type="email" class="form-control" required maxlength="255"
                           value="{{ $isEditForm ? old('email') : $user->email }}">
                </div>
                <div class="col-md-4">
                    <label for="{{ $editId }}-role" class="form-label">Peran</label>
                    <select id="{{ $editId }}-role" name="role" class="form-select" required @disabled($isSelf)>
                        <option value="kasir" @selected($role === 'kasir')>Kasir</option>
                        <option value="admin" @selected($role === 'admin')>Admin</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label for="{{ $editId }}-phone" class="form-label">Telepon</label>
                    <input id="{{ $editId }}-phone" name="phone" type="tel" class="form-control" maxlength="20"
                           value="{{ $isEditForm ? old('phone') : $user->phone }}">
                </div>
                <div class="col-md-4">
                    <label for="{{ $editId }}-active" class="form-label">Status</label>
                    <select id="{{ $editId }}-active" name="is_active" class="form-select" required @disabled($isSelf)>
                        <option value="1" @selected((bool) $active)>Aktif</option>
                        <option value="0" @selected(!(bool) $active)>Nonaktif</option>
                    </select>
                </div>
                <div class="col-md-6">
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
                </div>
            </form>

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
        </details>
    @endforeach

    @if($users->isEmpty())
        <p class="mb-0">Belum ada pengguna.</p>
    @endif

    @if($users->hasPages())
        <div class="mt-3">{{ $users->links('pagination::bootstrap-5') }}</div>
    @endif
</div>
@endsection
