@extends('layouts.app')

@section('title', 'Laporan Kedaluwarsa')

@section('content')
<div class="container-fluid">
    <h3 class="fw-bold mb-3">Laporan Kedaluwarsa Obat</h3>
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('reports.expiry') }}" class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label for="status" class="form-label">Status kedaluwarsa</label>
                    <select id="status" name="status" class="form-select">
                        @foreach($statusLabels as $key => $label)
                            <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label for="start_date" class="form-label">Kedaluwarsa mulai</label>
                    <input type="date" name="start_date" id="start_date"
                           class="form-control" value="{{ $startDate }}">
                </div>
                <div class="col-md-4">
                    <label for="end_date" class="form-label">Kedaluwarsa sampai</label>
                    <input type="date" name="end_date" id="end_date"
                           class="form-control" value="{{ $endDate }}">
                </div>
                <div class="col-12 d-flex flex-wrap gap-2">
                    <button class="btn btn-success" type="submit">Tampilkan</button>
                    <a class="btn btn-outline-secondary" href="{{ route('reports.expiry') }}">Reset</a>
                    @if($totalBatch <= 1000)
                        <a class="btn btn-outline-primary"
                           href="{{ route('reports.expiry', $queryParams + ['cetak' => 1]) }}">
                            <i class="bi bi-printer"></i> Cetak Laporan
                        </a>
                    @endif
                </div>
            </form>
            @if($totalBatch > 1000)
                <p class="small text-muted mt-2 mb-0">Persempit filter agar dapat mencetak maksimal 1.000 entri stok.</p>
            @endif
        </div>
    </div>

    @include('reports.partials.expiry-summary')

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <h5>Rincian Stok</h5>
            <p class="text-muted">Menampilkan {{ $batches->firstItem() ?? 0 }}–{{ $batches->lastItem() ?? 0 }}
                dari {{ $totalBatch }} entri stok.</p>
            <div class="table-responsive record-view">
                @include('reports.partials.expiry-table')
            </div>
            {{ $batches->links('pagination::bootstrap-5') }}
        </div>
    </div>
</div>
@endsection
