@extends('layouts.app')
@section('title', 'Stok Opname')
@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
        <div><h3 class="fw-bold mb-1">Stok Opname</h3><p class="text-muted mb-0">Cocokkan jumlah fisik dengan stok sistem per entri kedaluwarsa.</p></div>
        <a href="{{ route('batches.index') }}" class="btn btn-outline-secondary"><i class="bi bi-box-seam"></i> Manajemen stok</a>
    </div>
    @unless($ready)
        <div class="alert alert-warning">Fitur stok opname belum aktif. Jalankan migrasi fitur setelah membuat backup database.</div>
    @else
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <form method="GET" action="{{ route('opnames.index') }}" class="mb-3">
                <label for="opnameSearch" class="form-label">Cari obat</label>
                <div class="input-group">
                    <input type="search" name="search" id="opnameSearch" class="form-control" maxlength="100"
                           placeholder="Nama atau kode obat" value="{{ $search }}">
                    <button type="submit" class="btn btn-success"><i class="bi bi-search"></i> Cari</button>
                    <a href="{{ route('opnames.index') }}" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>
            <p class="small text-muted">Pilih entri stok, hitung semua unit fisik untuk entri tersebut, lalu simpan. Stok nol tetap ditampilkan untuk pemeriksaan.</p>
            @forelse($batches as $batch)
                <details class="border rounded p-3 mb-2">
                    <summary>
                        <span class="fw-semibold">{{ $batch->medicine->name }}</span>
                        <span class="badge bg-light text-dark border ms-1">{{ $batch->remaining_quantity }} {{ $batch->medicine->unit }}</span>
                        <span class="d-block small text-muted mt-1">{{ $batch->medicine->medicine_code }} · Masuk {{ $batch->received_date?->format('d/m/Y') ?? '-' }} · Kedaluwarsa {{ $batch->expiry_date?->format('d/m/Y') ?? '-' }} · Entri #{{ $batch->id }}</span>
                    </summary>
                    @if($batch->expiry_date?->lt(now()->startOfDay()))
                        <div class="alert alert-warning py-2 small mt-2 mb-0">Entri kedaluwarsa: hitung stok fisik, tetapi obat tetap tidak layak dijual.</div>
                    @endif
                    <form method="POST" action="{{ route('opnames.store', $batch) }}" class="row g-3 mt-1" data-opname-form>
                        @csrf
                        <input type="hidden" name="expected_quantity" value="{{ $batch->remaining_quantity }}">
                        <input type="hidden" name="request_token" value="{{ \Illuminate\Support\Str::uuid() }}">
                        <div class="col-6 col-md-4"><label for="count-{{ $batch->id }}" class="form-label">Jumlah fisik</label>
                            <input type="number" name="counted_quantity" id="count-{{ $batch->id }}" min="0" max="2147483647" step="1" class="form-control" inputmode="numeric" required>
                        </div>
                        <div class="col-6 col-md-3"><label class="form-label">Selisih</label><output class="form-control" data-difference>—</output></div>
                        <div class="col-12 col-md-5"><label for="notes-{{ $batch->id }}" class="form-label">Catatan pemeriksaan</label>
                            <input type="text" name="notes" id="notes-{{ $batch->id }}" class="form-control" maxlength="500" placeholder="Contoh: hitung fisik rutin" required>
                        </div>
                        <div class="col-12"><button type="submit" class="btn btn-success"><i class="bi bi-check-circle"></i> Simpan hasil opname</button></div>
                    </form>
                </details>
            @empty
                <p class="text-muted mb-0">Tidak ada entri stok yang cocok.</p>
            @endforelse
            <div class="mt-3">{{ $batches->links('pagination::bootstrap-5') }}</div>
        </div>
    </div>
    <div class="card border-0 shadow-sm"><div class="card-body">
        <h5 class="fw-bold mb-3">Riwayat stok opname</h5>
        <div class="table-responsive record-view">
            <table class="table align-middle table-hover">
                <thead class="table-light"><tr><th>Tanggal</th><th>Obat</th><th>Entri</th><th>Stok sistem</th><th>Fisik</th><th>Selisih</th><th>Petugas</th><th>Catatan</th></tr></thead>
                <tbody>
                @forelse($history as $opname)
                    <tr>
                        <td>{{ $opname->counted_at->format('d/m/Y H:i') }}</td><td>{{ $opname->medicine_name }}<small class="d-block text-muted">{{ $opname->medicine_code }}</small></td>
                        <td>#{{ $opname->medicine_batch_id ?? '-' }}<small class="d-block text-muted">{{ $opname->expiry_date?->format('d/m/Y') ?? '-' }}</small></td>
                        <td>{{ $opname->expected_quantity }}</td><td>{{ $opname->counted_quantity }}</td>
                        <td><span class="badge {{ $opname->difference < 0 ? 'bg-danger' : ($opname->difference > 0 ? 'bg-success' : 'bg-secondary') }}">{{ $opname->difference > 0 ? '+' : '' }}{{ $opname->difference }}</span></td>
                        <td>{{ $opname->user_name }}</td><td>{{ $opname->notes }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted">Belum ada stok opname.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $history->links('pagination::bootstrap-5') }}
    </div></div>
    @endunless
</div>
@endsection

@push('scripts')
<script>
document.querySelectorAll('[data-opname-form]').forEach(form => {
    const quantity = form.elements.counted_quantity;
    const expected = Number(form.elements.expected_quantity.value);
    const difference = form.querySelector('[data-difference]');
    quantity.addEventListener('input', () => {
        const delta = Number(quantity.value) - expected;
        difference.textContent = quantity.value === '' || !quantity.validity.valid ? '—' : (delta > 0 ? '+' : '') + delta;
    });
    form.addEventListener('submit', event => {
        if (!confirm('Simpan hasil pemeriksaan dan sesuaikan stok sistem?')) event.preventDefault();
    });
});
</script>
@endpush
