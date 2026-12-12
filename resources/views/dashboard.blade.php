@extends('layouts.app')

@section('title', 'Dashboard')

@push('styles')
<style>
    .welcome-card {
        background: linear-gradient(120deg, #087f5b, #20a879);
        color: white;
        padding: 28px;
        border-radius: 16px;
        margin-bottom: 25px;
    }

    .welcome-card h3 {
        font-weight: 700;
    }

    .stat-card {
        background: white;
        padding: 22px;
        border-radius: 14px;
        box-shadow: 0 3px 15px rgba(0,0,0,.04);
        height: 100%;
        border-left: 5px solid #087f5b;
    }

    .stat-icon {
        width: 52px;
        height: 52px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 12px;
        font-size: 25px;
    }

    .icon-green {
        background: #d3f9e8;
        color: #087f5b;
    }

    .icon-blue {
        background: #dbeafe;
        color: #1971c2;
    }

    .icon-orange {
        background: #fff0d9;
        color: #e67700;
    }

    .icon-purple {
        background: #eee5ff;
        color: #7048e8;
    }

    .stat-number {
        font-size: 28px;
        font-weight: 700;
        margin-bottom: 0;
        color: #263238;
    }

    .stat-label {
        color: #7b8794;
        font-size: 14px;
    }

    .menu-card {
        background: white;
        border-radius: 14px;
        padding: 22px;
        text-decoration: none;
        color: #263238;
        display: block;
        height: 100%;
        box-shadow: 0 3px 15px rgba(0,0,0,.04);
        transition: .2s;
    }

    .menu-card:hover {
        transform: translateY(-4px);
        color: #087f5b;
        box-shadow: 0 6px 20px rgba(0,0,0,.09);
    }

    .menu-card i {
        font-size: 30px;
        color: #087f5b;
        display: block;
        margin-bottom: 12px;
    }

    .menu-card h6 {
        font-weight: 700;
    }

    .info-card {
        background: white;
        padding: 22px;
        border-radius: 14px;
        box-shadow: 0 3px 15px rgba(0,0,0,.04);
    }
</style>
@endpush

@section('content')

<div class="welcome-card">
    <div class="row align-items-center">
        <div class="col-md-8">
            <p class="mb-2">SISTEM INFORMASI MANAJEMEN APOTEK</p>

            <h3>Selamat Datang, {{ auth()->user()->name }}!</h3>

            <p class="mb-0">
                Selamat bekerja di Apotek Intan Farma.
                Semoga hari Anda menyenangkan.
            </p>
        </div>

        <div class="col-md-4 text-md-end mt-3 mt-md-0">
            <i class="bi bi-capsule-pill" style="font-size: 75px;"></i>
        </div>
    </div>
</div>

{{-- RINGKASAN DATA --}}

<div class="row g-3 mb-4">

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <p class="stat-label">Total Obat</p>
                    <h3 class="stat-number">{{ number_format($totalObat) }}</h3>
                </div>

                <div class="stat-icon icon-green">
                    <i class="bi bi-capsule"></i>
                </div>
            </div>
            <small class="text-muted">Obat terdaftar</small>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <p class="stat-label">Total Pelanggan</p>
                    <h3 class="stat-number">{{ number_format($totalPelanggan) }}</h3>
                </div>

                <div class="stat-icon icon-blue">
                    <i class="bi bi-people"></i>
                </div>
            </div>
            <small class="text-muted">Pelanggan terdaftar</small>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <p class="stat-label">Total Transaksi</p>
                    <h3 class="stat-number">{{ number_format($totalTransaksi) }}</h3>
                </div>

                <div class="stat-icon icon-orange">
                    <i class="bi bi-cart-check"></i>
                </div>
            </div>
            <small class="text-muted">Seluruh transaksi</small>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <p class="stat-label">Total Stok</p>
                    <h3 class="stat-number">{{ number_format($totalStok) }}</h3>
                </div>

                <div class="stat-icon icon-purple">
                    <i class="bi bi-box-seam"></i>
                </div>
            </div>
            <small class="text-muted">Unit stok obat</small>
        </div>
    </div>

</div>

{{-- MENU UTAMA --}}

<div class="d-flex justify-content-between align-items-center mb-3">
    <h5 class="fw-bold mb-0">Menu Utama</h5>
    <span class="text-muted small">{{ now()->format('d/m/Y') }}</span>
</div>

<div class="row g-3 mb-4">

    @if(auth()->user()->role === 'admin')

    <div class="col-6 col-md-4 col-xl-3">
        <a href="{{ route('categories.index') }}" class="menu-card">
            <i class="bi bi-grid"></i>
            <h6>Kategori Obat</h6>
            <small class="text-muted">Kelola kategori obat</small>
        </a>
    </div>

    <div class="col-6 col-md-4 col-xl-3">
        <a href="{{ route('medicines.index') }}" class="menu-card">
            <i class="bi bi-capsule"></i>
            <h6>Data Obat</h6>
            <small class="text-muted">Kelola data obat</small>
        </a>
    </div>

    <div class="col-6 col-md-4 col-xl-3">
        <a href="{{ route('batches.index') }}" class="menu-card">
            <i class="bi bi-box-seam"></i>
            <h6>Stok & Kedaluwarsa</h6>
            <small class="text-muted">Kelola stok dan batch</small>
        </a>
    </div>

    <div class="col-6 col-md-4 col-xl-3">
        <a href="{{ route('stock-movements.index') }}" class="menu-card">
            <i class="bi bi-arrow-left-right"></i>
            <h6>Riwayat Stok</h6>
            <small class="text-muted">Pergerakan stok obat</small>
        </a>
    </div>

    @endif

    <div class="col-6 col-md-4 col-xl-3">
        <a href="{{ route('customers.index') }}" class="menu-card">
            <i class="bi bi-people"></i>
            <h6>Pelanggan</h6>
            <small class="text-muted">Data pelanggan</small>
        </a>
    </div>

    <div class="col-6 col-md-4 col-xl-3">
        <a href="{{ route('sales.create') }}" class="menu-card">
            <i class="bi bi-cart-plus"></i>
            <h6>Transaksi Baru</h6>
            <small class="text-muted">Buat penjualan baru</small>
        </a>
    </div>

    <div class="col-6 col-md-4 col-xl-3">
        <a href="{{ route('sales.index') }}" class="menu-card">
            <i class="bi bi-receipt"></i>
            <h6>Daftar Transaksi</h6>
            <small class="text-muted">Riwayat penjualan</small>
        </a>
    </div>

    @if(auth()->user()->role === 'admin')

    <div class="col-6 col-md-4 col-xl-3">
        <a href="{{ route('reports.sales') }}" class="menu-card">
            <i class="bi bi-bar-chart"></i>
            <h6>Laporan Penjualan</h6>
            <small class="text-muted">Laporan transaksi</small>
        </a>
    </div>

    <div class="col-6 col-md-4 col-xl-3">
        <a href="{{ route('reports.expiry') }}" class="menu-card">
            <i class="bi bi-calendar-x"></i>
            <h6>Laporan Kedaluwarsa</h6>
            <small class="text-muted">Pantau masa berlaku obat</small>
        </a>
    </div>

    <div class="col-6 col-md-4 col-xl-3">
        <a href="{{ route('users.index') }}" class="menu-card">
            <i class="bi bi-person-gear"></i>
            <h6>Pengguna</h6>
            <small class="text-muted">Kelola admin dan kasir</small>
        </a>
    </div>

    @endif

</div>

{{-- INFORMASI AKUN --}}

<div class="info-card">
    <h5 class="fw-bold mb-3">
        <i class="bi bi-person-circle text-success"></i>
        Informasi Akun
    </h5>

    <div class="row">
        <div class="col-md-4 mb-2">
            <small class="text-muted">Nama Pengguna</small>
            <p class="fw-semibold mb-0">{{ auth()->user()->name }}</p>
        </div>

        <div class="col-md-4 mb-2">
            <small class="text-muted">Email</small>
            <p class="fw-semibold mb-0">{{ auth()->user()->email }}</p>
        </div>

        <div class="col-md-4 mb-2">
            <small class="text-muted">Hak Akses</small>
            <p class="mb-0">
                <span class="badge bg-success">
                    {{ strtoupper(auth()->user()->role) }}
                </span>
            </p>
        </div>
    </div>
</div>

@endsection