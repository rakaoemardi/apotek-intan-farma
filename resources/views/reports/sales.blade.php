@extends('layouts.app')

@section('title', 'Laporan Penjualan')

@section('content')
<div class="container-fluid">
    <h3 class="fw-bold mb-3">Laporan Penjualan</h3>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('reports.sales') }}" class="row g-3 align-items-end" id="salesReportFilters">
                <div class="col-md-4 col-xl-3">
                    <label for="period" class="form-label">Periode laporan</label>
                    <select id="period" name="period" class="form-select">
                        @foreach($periodLabels as $value => $label)
                            <option value="{{ $value }}" @selected($period === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4 col-xl-3" data-filter-field="reference">
                    <label for="period_date" class="form-label">Tanggal acuan</label>
                    <input type="date" id="period_date" name="period_date" class="form-control"
                           value="{{ $periodDate }}" aria-describedby="periodDateHelp">
                </div>
                <div class="col-md-4 col-xl-3" data-filter-field="custom">
                    <label for="start_date" class="form-label">Tanggal awal</label>
                    <input type="date" id="start_date" name="start_date" class="form-control" value="{{ $startDate }}">
                </div>
                <div class="col-md-4 col-xl-3" data-filter-field="custom">
                    <label for="end_date" class="form-label">Tanggal akhir</label>
                    <input type="date" id="end_date" name="end_date" class="form-control" value="{{ $endDate }}">
                </div>
                <div class="col-md-4 col-xl-3">
                    <label for="user_id" class="form-label">Petugas kasir</label>
                    <select id="user_id" name="user_id" class="form-select">
                        <option value="">Semua petugas</option>
                        @foreach($cashiers as $cashier)
                            <option value="{{ $cashier['id'] }}" @selected($userId === $cashier['id'])>{{ $cashier['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12" data-filter-field="reference">
                    <p id="periodDateHelp" class="text-muted small mb-0">Pilih tanggal di dalam periode yang diinginkan.</p>
                </div>
                <div class="col-12 d-flex gap-2 flex-wrap">
                    <button type="submit" class="btn btn-success"><i class="bi bi-funnel" aria-hidden="true"></i> Tampilkan</button>
                    <a href="{{ route('reports.sales') }}" class="btn btn-outline-secondary">Reset</a>
                    @if($totalTransaksi <= \App\Support\SalesReportExcel::MAX_TRANSACTIONS)
                        <a href="{{ route('reports.sales', $queryParams + ['export' => 'xlsx']) }}"
                           class="btn btn-outline-success"><i class="bi bi-file-earmark-excel" aria-hidden="true"></i> Export Excel</a>
                    @endif
                    @if($totalTransaksi <= 1000)
                        <a href="{{ route('reports.sales', $queryParams + ['cetak' => 1]) }}"
                           class="btn btn-outline-primary"><i class="bi bi-printer" aria-hidden="true"></i> Cetak Laporan</a>
                    @endif
                </div>
            </form>
            <div class="border-top pt-3 mt-3 small" id="activeReportFilters">
                <span class="text-muted">Periode aktif:</span>
                <strong>{{ $periodLabels[$period] }}</strong> · {{ $startDate ?? 'Awal data' }} – {{ $endDate ?? 'Akhir data' }}
                <span class="text-muted d-block d-md-inline ms-md-3">Petugas:</span> <strong>{{ $cashierLabel }}</strong>
            </div>
            @if($totalTransaksi > \App\Support\SalesReportExcel::MAX_TRANSACTIONS)
                <small class="text-muted d-block mt-2">Persempit periode atau pilih petugas untuk export maksimal 50.000 transaksi per file Excel.</small>
            @endif
            @if($totalTransaksi > 1000)
                <small class="text-muted d-block mt-2">Persempit periode atau pilih petugas untuk mencetak maksimal 1.000 transaksi.</small>
            @endif
        </div>
    </div>

    @include('reports.partials.sales-summary')

    @include('reports.partials.sales-chart', ['chartMetric' => 'revenue'])
    @include('reports.partials.sales-chart', ['chartMetric' => 'profit'])
    @include('reports.partials.top-medicines')
</div>
@endsection

@push('scripts')
<script>
(() => {
    const form = document.getElementById('salesReportFilters');
    const period = form.querySelector('#period');
    const help = form.querySelector('#periodDateHelp');
    const messages = {
        daily: 'Laporan untuk tanggal yang dipilih.',
        weekly: 'Satu minggu kalender, Senin sampai Minggu.',
        monthly: 'Satu bulan kalender dari tanggal acuan.',
        yearly: 'Satu tahun kalender dari tanggal acuan.',
    };
    function updateFields() {
        const reference = !['custom', 'all'].includes(period.value);
        const custom = period.value === 'custom';
        form.querySelectorAll('[data-filter-field]').forEach(field => {
            const visible = field.dataset.filterField === 'reference' ? reference : custom;
            field.hidden = !visible;
            field.querySelectorAll('input').forEach(input => input.disabled = !visible);
        });
        help.textContent = messages[period.value] || '';
    }
    period.addEventListener('change', updateFields);
    updateFields();
})();
</script>
@endpush
