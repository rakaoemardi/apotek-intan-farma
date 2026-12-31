<div class="row g-3 mb-3 report-summary">
    <div class="col-md-3">
        <div class="card h-100 border-0 shadow-sm"><div class="card-body">
            <small>Sudah Kedaluwarsa</small>
            <h4 class="text-danger">{{ number_format($expiredCount, 0, ',', '.') }} entri stok</h4>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card h-100 border-0 shadow-sm"><div class="card-body">
            <small>Segera Kedaluwarsa (90 Hari)</small>
            <h4 class="text-warning">{{ number_format($nearCount, 0, ',', '.') }} entri stok</h4>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card h-100 border-0 shadow-sm"><div class="card-body">
            <small>Total Stok Tersisa</small>
            <h4>{{ number_format($totalStok, 0, ',', '.') }}</h4>
            <small>{{ number_format($totalBatch, 0, ',', '.') }} entri stok</small>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card h-100 border-0 shadow-sm"><div class="card-body">
            <small>Nilai Modal Stok Tersisa</small>
            <h4>Rp {{ number_format($totalModal, 2, ',', '.') }}</h4>
        </div></div>
    </div>
</div>
<p class="small text-muted">Ringkasan sesuai filter aktif, berdasarkan stok tersisa dan harga beli masing-masing entri stok. Status dihitung per {{ $today }}.</p>
