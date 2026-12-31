@extends('layouts.app')

@section('title', 'Dashboard')

@push('styles')
<style>
    .dashboard-chart { display:flex; gap:.4rem; overflow-x:auto; padding:.4rem .15rem .65rem; }
    .dashboard-chart-bar { flex:1 0 30px; min-width:30px; border:0; background:transparent; padding:0; color:#405c50; }
    .dashboard-bar-track { height:120px; display:flex; align-items:flex-end; justify-content:center; background:#f1f6f3; border-radius:7px; overflow:hidden; }
    .dashboard-bar-track > span { display:block; width:80%; background:#087f5b; border-radius:5px 5px 0 0; }
    .dashboard-chart-bar:hover .dashboard-bar-track > span, .dashboard-chart-bar[aria-pressed="true"] .dashboard-bar-track > span { background:#c78118; }
    .dashboard-chart-bar small { display:block; font-size:.65rem; margin-top:.45rem; white-space:nowrap; }
    .dashboard-chart-bar:focus-visible { outline:2px solid #087f5b; outline-offset:2px; }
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

    @media (max-width: 575.98px) {
        .welcome-card { padding: 18px; margin-bottom: 18px; }
        .welcome-card .col-md-4 { display: none; }
        .stat-card { padding: 14px 12px; }
        .stat-card .stat-icon { width: 38px; height: 38px; font-size: 20px; flex-shrink: 0; }
        .stat-card .stat-number { font-size: 22px; }
        .stat-card .stat-label { font-size: 12px; margin-bottom: 5px; }
        .menu-card { padding: 16px 13px; min-height: 108px; }
        .menu-card i { font-size: 24px; margin-bottom: 8px; }
        .menu-card h6 { font-size: .88rem; }
        .menu-card small { font-size: .73rem; }
        .menu-card:active { transform: scale(.98); }
        }

    .info-card {
        background: white;
        padding: 22px;
        border-radius: 14px;
        box-shadow: 0 3px 15px rgba(0,0,0,.04);
    }
    @media (max-width: 575.98px) { .info-card { padding: 16px; } }
</style>
@endpush

@section('content')

<div class="welcome-card">
    <div class="row align-items-center">
        <div class="col-md-8">
            <p class="mb-2 fw-semibold">Apotek Intan Farma</p>

            <h3>Selamat Datang, {{ auth()->user()->name }}!</h3>

            <p class="mb-0">
                Pantau stok obat dan transaksi dari dashboard.
            </p>
        </div>

        <div class="col-md-4 text-md-end mt-3 mt-md-0">
            <i class="bi bi-capsule-pill" style="font-size: 75px;"></i>
        </div>
    </div>
</div>

{{-- RINGKASAN DATA --}}

<div class="row g-3 mb-4">

    <div class="col-6 col-sm-6 col-xl-4">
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



    <div class="col-6 col-sm-6 col-xl-4">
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
            <small class="text-muted">{{ $isAdmin ? "Transaksi selesai" : "Transaksi Anda" }}</small>
        </div>
    </div>

    <div class="col-12 col-sm-12 col-xl-4">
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

{{-- KINERJA HARI INI DAN GRAFIK PERIODE --}}
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h5 class="fw-bold mb-0">Kinerja hari ini</h5>
    <span class="text-muted small">{{ $isAdmin ? 'Seluruh petugas' : 'Transaksi Anda' }} · {{ now()->format('d/m/Y') }}</span>
</div>
<div class="row g-3 mb-4">
    <div class="col-12 col-md-{{ $isAdmin ? '4' : '6' }}">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <span class="text-muted small">Penjualan hari ini</span>
            <div class="h4 fw-bold text-success mt-1 mb-0" data-dashboard-revenue>Rp {{ number_format($revenueToday, 0, ',', '.') }}</div>
        </div></div>
    </div>
    <div class="col-{{ $isAdmin ? '6 col-md-4' : '12 col-md-6' }}">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <span class="text-muted small">Transaksi hari ini</span>
            <div class="h4 fw-bold mt-1 mb-0">{{ number_format($transactionToday) }}</div>
        </div></div>
    </div>
    @if($isAdmin)
    <div class="col-6 col-md-4">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <span class="text-muted small">Laba kotor hari ini</span>
            <div class="h4 fw-bold mt-1 mb-0 {{ $profitToday < 0 ? 'text-danger' : 'text-success' }}">Rp {{ number_format($profitToday, 0, ',', '.') }}</div>
        </div></div>
    </div>
    @endif
</div>
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <div class="d-flex justify-content-between flex-wrap align-items-start gap-3">
            <div>
                <h5 class="fw-bold mb-1">Grafik penjualan</h5>
                <div class="text-muted small">{{ $days }} hari terakhir · {{ number_format($transactionPeriod) }} transaksi</div>
                <h3 class="text-success fw-bold mt-2 mb-0">Rp {{ number_format($revenuePeriod, 0, ',', '.') }}</h3>
            </div>
            <div class="btn-group" role="group" aria-label="Periode grafik">
                @foreach([7,14,30] as $period)
                    <a class="btn {{ $days === $period ? 'btn-success' : 'btn-outline-success' }}"
                       @if($days === $period) aria-current="page" @endif
                       href="{{ route('dashboard', ['days' => $period]) }}">{{ $period }} hari</a>
                @endforeach
            </div>
        </div>
        @php($maxRevenue = max(1, max(array_column($daily, 'revenue'))))
        <div class="dashboard-chart mt-4" aria-label="Grafik penjualan per hari">
            @foreach($daily as $point)
                <button type="button" class="dashboard-chart-bar" data-date="{{ $point['full_date'] }}"
                        data-revenue="{{ number_format($point['revenue'], 0, ',', '.') }}"
                        data-transactions="{{ $point['transactions'] }}"
                        aria-label="{{ $point['full_date'] }}: Rp {{ number_format($point['revenue'], 0, ',', '.') }}, {{ $point['transactions'] }} transaksi">
                    <span class="dashboard-bar-track"><span style="height: {{ max(0, min(100, $point['revenue'] / $maxRevenue * 100)) }}%"></span></span>
                    <small>{{ $point['date'] }}</small>
                </button>
            @endforeach
        </div>
        <div id="dashboardChartDetail" class="small mt-3 text-muted" aria-live="polite">Pilih batang untuk melihat nilai penjualan dan jumlah transaksi.</div>
        <details class="mt-3">
            <summary class="text-success fw-semibold">Data grafik per tanggal</summary>
            <div class="table-responsive">
                <table class="table table-sm mt-2"><thead><tr><th>Tanggal</th><th>Penjualan</th><th>Transaksi</th></tr></thead>
                <tbody>@foreach($daily as $point)<tr><td>{{ $point['full_date'] }}</td><td>Rp {{ number_format($point['revenue'], 0, ',', '.') }}</td><td>{{ $point['transactions'] }}</td></tr>@endforeach</tbody></table>
            </div>
        </details>
    </div>
</div>
@if($isAdmin)
<div class="row g-3 mb-4">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <h5 class="fw-bold mb-3">Peringatan stok</h5>
            <a class="d-flex align-items-center justify-content-between py-2 text-decoration-none text-body" href="{{ route('batches.index') }}"><span>Stok layak jual menipis</span><span class="badge bg-warning text-dark">{{ $lowStock }} obat</span></a>
            <a class="d-flex align-items-center justify-content-between py-2 text-decoration-none text-body" href="{{ route('reports.expiry', ['status' => 'near']) }}"><span>Kedaluwarsa dalam 90 hari</span><span class="badge bg-warning text-dark">{{ $nearExpiry }} entri</span></a>
            <a class="d-flex align-items-center justify-content-between py-2 text-decoration-none text-body" href="{{ route('reports.expiry', ['status' => 'expired']) }}"><span>Sudah kedaluwarsa</span><span class="badge bg-danger">{{ $expired }} entri</span></a>
        </div></div>
    </div>
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <h5 class="fw-bold mb-3"><i class="bi bi-shield-check text-success"></i> Backup database</h5>
            @if($lastBackup)
                <p class="fw-semibold mb-1">Backup terakhir: {{ \Illuminate\Support\Carbon::createFromTimestamp($lastBackup, config('app.timezone'))->format('d/m/Y H:i') }}</p>
            @else
                <p class="fw-semibold text-warning mb-1">Belum ada backup terverifikasi.</p>
            @endif
            <small class="text-muted">Jadwal harian pukul 02.00 menggunakan scheduler server.</small>
        </div></div>
    </div>
</div>
@endif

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
            <small class="text-muted">Pantau stok obat</small>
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
        <a href="{{ route('opnames.index') }}" class="menu-card">
            <i class="bi bi-clipboard-check"></i><h6>Stok Opname</h6><small class="text-muted">Hitung dan sesuaikan stok</small>
        </a>
    </div>
    <div class="col-6 col-md-4 col-xl-3">
        <a href="{{ route('audit.index') }}" class="menu-card">
            <i class="bi bi-clock-history"></i><h6>Audit Aktivitas</h6><small class="text-muted">Riwayat perubahan pengguna</small>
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
@push('scripts')
<script>
const dashboardChart = document.querySelector('.dashboard-chart');
if (dashboardChart) dashboardChart.scrollLeft = dashboardChart.scrollWidth;
document.querySelectorAll('.dashboard-chart-bar').forEach(button => {
    button.setAttribute('aria-pressed', 'false');
    button.addEventListener('click', () => {
        document.querySelectorAll('.dashboard-chart-bar').forEach(item => item.setAttribute('aria-pressed', String(item === button)));
        document.getElementById('dashboardChartDetail').textContent = button.dataset.date + ' · Rp ' + button.dataset.revenue + ' · ' + button.dataset.transactions + ' transaksi';
    });
});
</script>
@endpush
