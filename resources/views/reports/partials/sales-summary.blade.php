<div class="row g-3 mb-3 report-summary">
    <div class="col-md-3">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <small>Jumlah Transaksi</small>
            <h4>{{ number_format($totalTransaksi, 0, ',', '.') }}</h4>
            <small>Jumlah unit terjual: {{ number_format($totalItem, 0, ',', '.') }}</small>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <small>Total Penjualan</small>
            <h4 class="text-success">Rp {{ number_format($totalPenjualan, 2, ',', '.') }}</h4>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <small>Total Harga Modal</small>
            <h4>Rp {{ number_format($totalModal, 2, ',', '.') }}</h4>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <small>Laba Kotor</small>
            <h4 class="{{ $labaKotor < 0 ? 'text-danger' : 'text-primary' }}">
                Rp {{ number_format($labaKotor, 2, ',', '.') }}
            </h4>
        </div></div>
    </div>
</div>
<p class="small text-muted">Laba kotor adalah penjualan bersih dikurangi harga modal obat terjual, sebelum biaya operasional.</p>
@if($missingDetails > 0)
    <p class="alert alert-warning">{{ $missingDetails }} transaksi tidak memiliki detail obat. Harga modal dan laba kotor perlu diverifikasi.</p>
@endif
