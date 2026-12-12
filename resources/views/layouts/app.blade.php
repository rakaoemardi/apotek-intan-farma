<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>@yield('title', 'Dashboard') Apotek Intan Farma</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <style>
        body {
            background: #f4f7fb;
            font-family: Arial, sans-serif;
        }

        .sidebar {
            width: 260px;
            min-height: 100vh;
            background: #087f5b;
            position: fixed;
            left: 0;
            top: 0;
            color: white;
            z-index: 1000;
            transition: .3s;
        }

        .brand {
            padding: 25px 20px;
            font-size: 22px;
            font-weight: bold;
            border-bottom: 1px solid rgba(255,255,255,.2);
        }

        .sidebar a {
            display: block;
            color: white;
            text-decoration: none;
            padding: 12px 22px;
            margin: 4px 12px;
            border-radius: 8px;
        }

        .sidebar a:hover,
        .sidebar a.active {
            background: rgba(255,255,255,.2);
        }

        .sidebar a i {
            margin-right: 10px;
        }

        .main-content {
            margin-left: 260px;
            padding: 25px;
        }

        .topbar {
            background: white;
            padding: 15px 25px;
            border-radius: 12px;
            margin-bottom: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,.04);
        }

        .content-card {
            background: white;
            border-radius: 12px;
            padding: 22px;
            box-shadow: 0 2px 10px rgba(0,0,0,.04);
        }

        .stat-card {
            border: none;
            border-radius: 12px;
            padding: 22px;
            color: white;
        }

        .stat-card h3 {
            font-size: 28px;
            font-weight: bold;
        }

        .stat-card i {
            font-size: 32px;
            opacity: .8;
        }

        .bg-green { background: #087f5b; }
        .bg-blue { background: #1971c2; }
        .bg-orange { background: #f08c00; }
        .bg-purple { background: #7048e8; }

        @media(max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
                <li class="nav-item">
                    <a href="{{ route('batches.index') }}" class="nav-link">
                        <i class="bi bi-box-seam"></i>
                        Manajemen Stok
                    </a>
                </li>

                <li class="nav-item">
                    <a href="{{ route('batches.create') }}" class="nav-link">
                        <i class="bi bi-plus-circle"></i>
                        Stok Masuk
                    </a>
                </li>
            }

            .sidebar.show {
                transform: translateX(0);
            }

            .main-content {
                margin-left: 0;
                padding: 15px;
            }
        }
    </style>

    @stack('styles')
</head>

<body>

<div class="sidebar" id="sidebar">

    <div class="brand">
        <i class="bi bi-capsule-pill"></i>
        Apotek Intan Farma
    </div>

    <div class="mt-3">
        <a href="{{ route('dashboard') }}">
            <i class="bi bi-speedometer2"></i> Dashboard
        </a>

        @if(auth()->user()->role === 'admin')
            <a href="{{ route('categories.index') }}">
                <i class="bi bi-grid"></i> Kategori Obat
            </a>

            <a href="{{ route('medicines.index') }}">
                <i class="bi bi-capsule"></i> Data Obat
            </a>

            <a href="{{ route('batches.index') }}">
                <i class="bi bi-box-seam"></i> Stok & Kedaluwarsa
            </a>

            <a href="{{ route('stock-movements.index') }}">
                <i class="bi bi-arrow-left-right"></i> Riwayat Stok
            </a>
        @endif

        <a href="{{ route('customers.index') }}">
            <i class="bi bi-people"></i> Pelanggan
        </a>

        <a href="{{ route('sales.index') }}">
            <i class="bi bi-cart"></i> Transaksi Penjualan
        </a>

        @if(auth()->user()->role === 'admin')
            <a href="{{ route('payments.index') }}">
                <i class="bi bi-wallet2"></i> Pembayaran
            </a>

            <a href="{{ route('reports.sales') }}">
                <i class="bi bi-bar-chart"></i> Laporan Penjualan
            </a>

            <a href="{{ route('reports.expiry') }}">
                <i class="bi bi-calendar-x"></i> Laporan Kedaluwarsa
            </a>

            <a href="{{ route('users.index') }}">
                <i class="bi bi-person-gear"></i> Pengguna
            </a>
        @endif

        <hr class="mx-3">

        <form action="{{ route('logout') }}" method="POST" class="px-3">
            @csrf
            <button class="btn btn-danger w-100">
                <i class="bi bi-box-arrow-right"></i> Logout
            </button>
        </form>
    </div>
</div>

<div class="main-content">

    <div class="topbar d-flex justify-content-between align-items-center">
        <div>
            <button class="btn btn-outline-success d-md-none me-2"
                    onclick="document.getElementById('sidebar').classList.toggle('show')">
                <i class="bi bi-list"></i>
            </button>

            <strong>@yield('title', 'Dashboard')</strong>
        </div>

        <div class="text-end">
            <strong>{{ auth()->user()->name }}</strong>
            <br>
            <small class="text-success text-uppercase">
                {{ auth()->user()->role }}
            </small>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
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

    @yield('content')

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

@stack('scripts')

</body>
</html>