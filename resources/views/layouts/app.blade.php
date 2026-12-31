@php
    $layoutIsAdmin = auth()->user()->role === 'admin';
    $layoutNavItems = [
        ['dashboard', 'dashboard', 'bi-speedometer2', 'Dashboard'],
    ];
    if ($layoutIsAdmin) {
        $layoutNavItems = array_merge($layoutNavItems, [
            ['categories.index', 'categories.*', 'bi-grid', 'Kategori Obat'],
            ['medicines.index', 'medicines.*', 'bi-capsule', 'Data Obat'],
            ['batches.index', 'batches.*', 'bi-box-seam', 'Stok & Kedaluwarsa'],
            ['stock-movements.index', 'stock-movements.*', 'bi-arrow-left-right', 'Riwayat Stok'],
            ['opnames.index', 'opnames.*', 'bi-clipboard-check', 'Stok Opname'],
        ]);
    }
    $layoutNavItems[] = ['sales.index', 'sales.*', 'bi-cart', 'Transaksi Penjualan'];
    if ($layoutIsAdmin) {
        $layoutNavItems = array_merge($layoutNavItems, [
            ['reports.sales', 'reports.sales*', 'bi-bar-chart', 'Laporan Penjualan'],
            ['reports.expiry', 'reports.expiry*', 'bi-calendar-x', 'Laporan Kedaluwarsa'],
            ['users.index', 'users.*', 'bi-person-gear', 'Pengguna'],
            ['audit.index', 'audit.*', 'bi-clock-history', 'Audit Aktivitas'],
        ]);
    }
    $layoutPageTitle = 'Apotek Intan Farma';
    foreach ($layoutNavItems as $layoutNavItem) {
        if (request()->routeIs($layoutNavItem[1])) {
            $layoutPageTitle = $layoutNavItem[3];
            break;
        }
    }
    if (request()->routeIs('sales.create')) $layoutPageTitle = 'Transaksi Baru';
    if (request()->routeIs('sales.show')) $layoutPageTitle = 'Detail Penjualan';
    if (request()->routeIs('batches.create')) $layoutPageTitle = 'Stok Masuk';
    if (request()->routeIs('batches.issueForm')) $layoutPageTitle = 'Stok Keluar';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>@yield('title', $layoutPageTitle) - Apotek Intan Farma</title>
    <meta name="theme-color" content="#087f5b">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --apotek-green: #087f5b;
            --sidebar-width: 260px;
        }

        body { background: #f4f7fb; font-family: Arial, sans-serif; }
        .sidebar {
            --bs-offcanvas-width: min(300px, calc(100vw - 32px));
            --bs-offcanvas-bg: var(--apotek-green);
            background: var(--apotek-green) !important;
            color: #fff;
            border: 0 !important;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 22px 18px;
            font-size: 20px;
            font-weight: 700;
            border-bottom: 1px solid rgba(255,255,255,.2);
            flex-shrink: 0;
        }

        .brand i { font-size: 26px; flex-shrink: 0; }
        .brand span { flex: 1; }
        .sidebar .offcanvas-body {
            display: flex;
            flex-direction: column;
            flex: 1 1 auto;
            min-height: 0;
            overflow-y: auto;
            padding: 12px 10px max(16px, env(safe-area-inset-bottom));
        }

        .sidebar nav a {
            display: flex;
            align-items: center;
            gap: 12px;
            color: white;
            text-decoration: none;
            font-size: .94rem;
            padding: 12px 14px;
            margin: 3px 0;
            border-radius: 10px;
            min-height: 46px;
        }

        .sidebar nav a i { font-size: 1.15rem; flex-shrink: 0; }
        .sidebar nav a:hover, .sidebar nav a:focus-visible { background: rgba(255,255,255,.14); }
        .sidebar nav a.active { background: #fff; color: var(--apotek-green); font-weight: 700; }

        .main-content { min-width: 0; padding: 24px; }
        .main-content .row > * { min-width: 0; }
        .main-content .card, .table-responsive { min-width: 0; }
        .topbar {
            background: white;
            padding: 14px 20px;
            border-radius: 12px;
            margin-bottom: 24px;
            box-shadow: 0 2px 10px rgba(0,0,0,.04);
            gap: 12px;
        }
        .topbar-heading { min-width: 0; display: flex; align-items: center; gap: 10px; }
        .topbar-heading strong { overflow-wrap: anywhere; }
        .topbar-user { min-width: 0; max-width: 40%; }
        .topbar-user strong { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .content-card { background: white; border-radius: 12px; padding: 22px; box-shadow: 0 2px 10px rgba(0,0,0,.04); }
        .stat-card { border: none; border-radius: 12px; padding: 22px; color: white; }
        .stat-card h3 { font-size: 28px; font-weight: bold; }
        .stat-card i { font-size: 32px; opacity: .8; }
        .bg-green { background: #087f5b; }
        .bg-blue { background: #1971c2; }
        .bg-orange { background: #f08c00; }
        .bg-purple { background: #7048e8; }
        .table-responsive { overscroll-behavior-x: contain; -webkit-overflow-scrolling: touch; }
        .pagination { flex-wrap: wrap; row-gap: 5px; }
        .mobile-nav { display: none; }

        @media (min-width: 992px) {
            .sidebar {
                position: fixed;
                inset: 0 auto 0 0;
                width: var(--sidebar-width);
                display: flex;
                flex-direction: column;
                z-index: 1000;
            }
            .main-content { margin-left: var(--sidebar-width); }
        }

        @media (max-width: 991.98px) {
            .main-content {
                margin: 0;
                padding: 12px 12px calc(84px + env(safe-area-inset-bottom));
            }

            .main-content > .container,
            .main-content > .container-fluid { padding-inline: 0; }

            .topbar {
                position: sticky;
                top: 0;
                z-index: 1020;
                margin: -12px -12px 15px;
                padding: 10px 12px;
                border-radius: 0 0 12px 12px;
                min-height: 64px;
            }
            .topbar-heading strong { font-size: .95rem; }
            .topbar-user { font-size: .82rem; }
            .topbar-user small { font-size: .65rem; }
            .topbar .btn { min-width: 44px; }

            .main-content > .container-fluid > .d-flex.justify-content-between,
            .main-content > .container > .d-flex.justify-content-between {
                flex-wrap: wrap;
                gap: 10px;
            }
            .main-content h3 { font-size: 1.4rem; }
            .main-content h4 { font-size: 1.2rem; }
            .main-content h1 { font-size: 1.55rem; }
            .main-content h1, .main-content h2, .main-content h3, .main-content h4,
            .main-content p, .main-content .text-muted { overflow-wrap: anywhere; }
            .main-content .card-body { padding: 14px; }
            .main-content .btn, .sidebar .btn { min-height: 44px; }
            .main-content .btn-sm { min-height: 40px; }
            .main-content .form-control, .main-content .form-select { min-height: 44px; font-size: 16px; }
            .main-content .table-responsive > table { min-width: 580px; }
            .main-content .pagination .page-link { min-height: 42px; display: flex; align-items: center; }

            .mobile-nav {
                display: grid;
                grid-auto-flow: column;
                grid-auto-columns: minmax(0, 1fr);
                position: fixed;
                inset: auto 0 0;
                z-index: 1030;
                background: #fff;
                border-top: 1px solid #e0e7e5;
                box-shadow: 0 -4px 18px rgba(8,61,45,.07);
                padding: 5px 5px calc(5px + env(safe-area-inset-bottom));
            }
            .mobile-nav a, .mobile-nav button {
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                gap: 3px;
                min-height: 53px;
                min-width: 0;
                background: transparent;
                border: 0;
                border-radius: 9px;
                color: #52635f;
                text-decoration: none;
                font-size: .69rem;
                font-weight: 600;
                line-height: 1.15;
                padding: 4px 1px;
            }
            .mobile-nav i { font-size: 1.3rem; line-height: 1; }
            .mobile-nav .active { background: #e1f5ed; color: #087f5b; }
            .mobile-nav :focus-visible { outline: 2px solid var(--apotek-green); outline-offset: -2px; }
        }

        @media print {
            .sidebar, .mobile-nav, .topbar { display: none !important; }
            .main-content { margin: 0; padding: 0; }
        }
    </style>
    @stack('styles')
    <link rel="stylesheet" href="{{ asset('css/apotek-responsive.css') }}">
</head>
<body>
<a class="skip-to-content" href="#mainContent">Langsung ke konten</a>

<aside class="sidebar offcanvas-lg offcanvas-start" tabindex="-1" id="sidebar" aria-labelledby="sidebarTitle">
    <div class="brand">
        <i class="bi bi-capsule-pill" aria-hidden="true"></i>
        <span id="sidebarTitle">Apotek<br>Intan Farma</span>
        <button type="button" class="btn-close btn-close-white d-lg-none" data-bs-dismiss="offcanvas"
                data-bs-target="#sidebar" aria-label="Tutup menu"></button>
    </div>
    <div class="offcanvas-body">
        <nav aria-label="Menu utama">
            @foreach($layoutNavItems as [$layoutRoute, $layoutPattern, $layoutIcon, $layoutLabel])
                <a href="{{ route($layoutRoute) }}"
                   @class(['active' => request()->routeIs($layoutPattern)])
                   @if(request()->routeIs($layoutPattern)) aria-current="page" @endif>
                    <i class="bi {{ $layoutIcon }}" aria-hidden="true"></i>
                    <span>{{ $layoutLabel }}</span>
                </a>
            @endforeach
        </nav>
        <div class="mt-auto pt-3">
            <hr>
            <form action="{{ route('logout') }}" method="POST">
                @csrf
                <button type="submit" class="btn btn-danger w-100">
                    <i class="bi bi-box-arrow-right" aria-hidden="true"></i> Keluar
                </button>
            </form>
        </div>
    </div>
</aside>

<main class="main-content" id="mainContent" tabindex="-1">
    <header class="topbar d-flex justify-content-between align-items-center">
        <div class="topbar-heading">
            <button type="button" class="btn btn-outline-success d-lg-none"
                    data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-controls="sidebar" aria-label="Buka menu">
                <i class="bi bi-list" aria-hidden="true"></i>
            </button>
            <strong>@yield('title', $layoutPageTitle)</strong>
        </div>
        <div class="topbar-user text-end">
            <strong title="{{ auth()->user()->name }}">{{ auth()->user()->name }}</strong>
            <small class="text-success text-uppercase">{{ auth()->user()->role }}</small>
        </div>
    </header>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="status">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup notifikasi"></button>
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger" role="alert">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @yield('content')
</main>

<nav class="mobile-nav d-lg-none" aria-label="Navigasi cepat">
    <a href="{{ route('dashboard') }}" @class(['active' => request()->routeIs('dashboard')])
       @if(request()->routeIs('dashboard')) aria-current="page" @endif>
        <i class="bi bi-house" aria-hidden="true"></i><span>Beranda</span>
    </a>
    @if($layoutIsAdmin)
        <a href="{{ route('batches.index') }}" @class(['active' => request()->routeIs('batches.*', 'stock-movements.*')])
           @if(request()->routeIs('batches.*', 'stock-movements.*')) aria-current="page" @endif>
            <i class="bi bi-box-seam" aria-hidden="true"></i><span>Stok</span>
        </a>
    @endif
    <a href="{{ route('sales.create') }}" @class(['active' => request()->routeIs('sales.create')])
       @if(request()->routeIs('sales.create')) aria-current="page" @endif>
        <i class="bi bi-cart-plus" aria-hidden="true"></i><span>Jual</span>
    </a>
    <a href="{{ route('sales.index') }}" @class(['active' => request()->routeIs('sales.*') && !request()->routeIs('sales.create')])
       @if(request()->routeIs('sales.*') && !request()->routeIs('sales.create')) aria-current="page" @endif>
        <i class="bi bi-receipt" aria-hidden="true"></i><span>Transaksi</span>
    </a>
    <button type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-controls="sidebar">
        <i class="bi bi-grid" aria-hidden="true"></i><span>Menu</span>
    </button>
</nav>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
@stack('scripts')
<script src="{{ asset('js/apotek-responsive.js') }}" defer></script>
</body>
</html>
