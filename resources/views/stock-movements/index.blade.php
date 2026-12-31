@extends('layouts.app')

@section('content')
<div class="container">
    <h1 class="mb-3">Pergerakan Stok</h1>
    <form method="GET"
      action="{{ url()->current() }}"
      class="row g-2 mb-4 align-items-end">

    <div class="col-md-4">
        <label class="form-label">
            Tipe Pergerakan Stok
        </label>

        <select name="type"
                class="form-select"
                onchange="this.form.submit()">

            <option value="">
                Semua Tipe
            </option>

            <option value="in"
                @selected(request('type') === 'in')>
                Stok Masuk
            </option>

            <option value="out"
                @selected(request('type') === 'out')>
                Stok Keluar
            </option>

        </select>
    </div>

    <div class="col-auto">
        <a href="{{ url()->current() }}"
           class="btn btn-outline-secondary">
            <i class="bi bi-arrow-clockwise"></i>
            Reset
        </a>
    </div>

</form>
    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('stock-movements.index') }}" class="row g-3 align-items-start">
                <div class="col-md-3">
                    <label for="start_date" class="form-label">Tanggal awal</label>
                    <input type="date" name="start_date" id="start_date" class="form-control @error('start_date') is-invalid @enderror"
                           value="{{ old('start_date', $filters['start_date'] ?? '') }}">
                    @error('start_date')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-3">
                    <label for="end_date" class="form-label">Tanggal akhir</label>
                    <input type="date" name="end_date" id="end_date" class="form-control @error('end_date') is-invalid @enderror"
                           value="{{ old('end_date', $filters['end_date'] ?? '') }}">
                    @error('end_date')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-6 d-flex gap-2 align-self-center flex-wrap mt-md-4">
                    <button type="submit" class="btn btn-primary">Tampilkan</button>
                    <a href="{{ route('stock-movements.index') }}" class="btn btn-outline-secondary">Semua tanggal</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body">
            <div class="mb-3 text-muted">
                Menampilkan {{ $movements->firstItem() ?? 0 }}–{{ $movements->lastItem() ?? 0 }}
                dari {{ $movements->total() }} pergerakan stok (20 per halaman)
            </div>
            <div class="table-responsive record-view">
    <table class="table table-bordered table-striped align-middle">
        <thead>
            <tr>
                <th>No.</th>
                <th>Tanggal</th>
                <th>Obat</th>
                <th>Tipe</th>
                <th>Jumlah</th>
                <th>Petugas</th>
                <th>Keterangan</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($movements as $movement)
                <tr>
                    <td>{{ $movements->firstItem() + $loop->index }}</td>
                    <td>{{ $movement->moved_at?->format('d/m/Y H:i') ?? '-' }}</td>
                    <td>{{ $movement->medicine->name ?? '-' }}</td>
                    <td>
                        @if($movement->movement_type === 'in')
                            <span class="badge bg-success">Masuk</span>
                        @elseif($movement->movement_type === 'out')
                            <span class="badge bg-danger">Keluar</span>
                        @else
                            {{ $movement->movement_type ?? '-' }}
                        @endif
                    </td>
                    <td>{{ $movement->quantity }}</td>
                    <td>
                        @if($movement->user)
                            {{ $movement->user->name }}
                            @if($movement->user->trashed())
                                <small class="text-muted">(dihapus)</small>
                            @endif
                        @else
                            <span class="text-muted">Tidak tercatat</span>
                        @endif
                    </td>
                    <td>{{ $movement->notes }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center">Tidak ada pergerakan stok pada periode ini.</td></tr>
            @endforelse
        </tbody>
    </table>
            </div>
            {{ $movements->links('pagination::bootstrap-5') }}
        </div>
    </div>
</div>
@endsection