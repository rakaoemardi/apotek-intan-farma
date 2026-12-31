@extends('layouts.app')

@section('title', 'Laporan Penjualan')

@section('content')
<div class="container-fluid">
    <h3 class="fw-bold mb-3">Laporan Penjualan</h3>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('reports.sales') }}" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label for="start_date" class="form-label">Tanggal awal</label>
                    <input type="date" id="start_date" name="start_date" class="form-control"
                           value="{{ $startDate }}">
                </div>
                <div class="col-md-3">
                    <label for="end_date" class="form-label">Tanggal akhir</label>
                    <input type="date" id="end_date" name="end_date" class="form-control"
                           value="{{ $endDate }}">
                </div>
                <div class="col-md-6 d-flex gap-2 flex-wrap">
                    <button type="submit" class="btn btn-success">Tampilkan</button>
                    <a href="{{ route('reports.sales', ['start_date' => '', 'end_date' => '']) }}"
                       class="btn btn-outline-secondary">Semua tanggal</a>
                    @if($totalTransaksi <= 1000)
                        <a href="{{ route('reports.sales', $queryParams + ['cetak' => 1]) }}"
                           class="btn btn-outline-primary"><i class="bi bi-printer"></i> Cetak Laporan</a>
                    @endif
                </div>
            </form>
            @if($totalTransaksi > 1000)
                <small class="text-muted d-block mt-2">Persempit tanggal untuk mencetak maksimal 1.000 transaksi.</small>
            @endif
        </div>
    </div>

    @include('reports.partials.sales-summary')

    @include('reports.partials.sales-chart')

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <h5>Rincian Transaksi</h5>
            <p class="text-muted mb-2">Menampilkan {{ $sales->firstItem() ?? 0 }}–{{ $sales->lastItem() ?? 0 }} dari {{ $totalTransaksi }} transaksi.</p>
            <div class="table-responsive record-view">
                @include('reports.partials.sales-table')
            </div>
            {{ $sales->links('pagination::bootstrap-5') }}
        </div>
    </div>
</div>
@endsection
