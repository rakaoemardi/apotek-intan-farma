<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivityLog extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'user_name', 'user_role', 'action', 'target', 'occurred_at'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    public const LABELS = [
        'login.authenticate' => 'Masuk ke aplikasi',
        'logout' => 'Keluar dari aplikasi',
        'categories.store' => 'Tambah kategori',
        'categories.update' => 'Edit kategori',
        'categories.destroy' => 'Hapus kategori',
        'medicines.store' => 'Tambah obat',
        'medicines.update' => 'Edit obat',
        'medicines.destroy' => 'Hapus obat',
        'batches.store' => 'Stok masuk',
        'batches.issue' => 'Stok keluar',
        'sales.store' => 'Penjualan baru',
        'sales.update' => 'Koreksi penjualan',
        'sales.destroy' => 'Hapus penjualan',
        'sales.items.update' => 'Koreksi item penjualan',
        'sales.items.destroy' => 'Hapus item penjualan',
        'users.store' => 'Tambah pengguna',
        'users.update' => 'Edit pengguna',
        'users.destroy' => 'Hapus pengguna',
        'opnames.store' => 'Simpan stok opname',
    ];
}
