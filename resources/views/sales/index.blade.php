@extends('layouts.app')

@section('content')

<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1">Transaksi Penjualan</h4>
            <p class="text-muted mb-0">Riwayat penjualan Apotek Intan Farma</p>
        </div>

        <a href="{{ route('sales.create') }}" class="btn btn-success">
            <i class="bi bi-cart-plus"></i> Transaksi Baru
        </a>
    </div>

    @if(session('success'))
        <div class="alert alert-success">
            {{ session('success') }}
        </div>
    @endif

    {{-- Filter transaksi penjualan --}}
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">

            @if ($errors->any())
                <div class="alert alert-danger">
                    @foreach ($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif

            <form method="GET"
                  action="{{ route('sales.index') }}"
                  class="row g-3 align-items-end">

                <div class="col-md-3">
                    <label class="form-label">
                        Tanggal Awal
                    </label>
                    <input type="date"
                           name="start_date"
                           class="form-control"
                           value="{{ old('start_date', request('start_date')) }}">
                </div>

                <div class="col-md-3">
                    <label class="form-label">
                        Tanggal Akhir
                    </label>
                    <input type="date"
                           name="end_date"
                           class="form-control"
                           value="{{ old('end_date', request('end_date')) }}">
                </div>

                @if (auth()->user()->role === 'admin')
                <div class="col-md-3">
                    <label class="form-label">
                        Petugas
                    </label>

                    <select name="user_id"
                            class="form-select">

                        <option value="">
                            Semua Petugas
                        </option>
                            @foreach ($users as $user)
                                <option value="{{ $user->id }}"
                                    @selected(old('user_id', request('user_id')) == $user->id)>
                                    {{ $user->name }}
                                </option>
                            @endforeach
                    </select>
                </div>
                @endif

                <div class="col-md-3">
                    <div class="d-flex gap-2">

                        <button type="submit"
                                class="btn btn-primary">
                            <i class="bi bi-search"></i>
                            Cari
                        </button>

                        <a href="{{ route('sales.index') }}"
                           class="btn btn-outline-secondary">
                            <i class="bi bi-arrow-clockwise"></i>
                            Reset
                        </a>

                    </div>
                </div>

            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body">

            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>No.</th>
                            <th>Invoice</th>
                            <th>Tanggal</th>
                            <th>Petugas</th>
                            <th>Total Penjualan</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>

                    <tbody>
                        @forelse($sales as $sale)
                            <tr>
                                <td>{{ $sales->firstItem() + $loop->index }}</td>
                                <td>{{ $sale->invoice_number }}</td>
                                <td>{{ $sale->sold_at?->format('d/m/Y H:i') }}</td>
                                <td>{{ $sale->user?->name ?? '-' }}</td>
                                <td class="fw-bold">
                                    Rp {{ number_format($sale->total, 2, ',', '.') }}
                                </td>
                                <td>
                                    <span class="badge {{ $sale->status === 'selesai' ? 'bg-success' : 'bg-secondary' }}">
                                        {{ ucfirst($sale->status) }}
                                    </span>
                                </td>
                                <td>
                                    <a href="{{ route('sales.show', $sale) }}"
                                       class="btn btn-sm btn-outline-primary">
                                        <i class="bi bi-eye"></i> Detail
                                    </a>
                                    @if(auth()->user()->role === 'admin' && in_array($sale->status, ['selesai', 'completed'], true))
                                        <a href="{{ route('sales.edit', $sale) }}"
                                           class="btn btn-sm btn-outline-warning">
                                            <i class="bi bi-pencil-square"></i> Edit
                                        </a>
                                        <form method="POST"
                                              action="{{ route('sales.destroy', $sale) }}"
                                              class="d-inline" data-sale-delete
                                              onsubmit="return confirm('Hapus transaksi ini? Stok akan dikembalikan ke batch asal.');">
                                            @csrf
                                            @method('DELETE')
                                            <input type="hidden" name="revision" value="{{ $sale->revision }}">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">
                                                <i class="bi bi-trash"></i> Hapus
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">
                                    Belum ada transaksi penjualan.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-center mt-3 gap-2">

                <div class="text-muted small">
                    @if ($sales->total() > 0)
                        Menampilkan {{ $sales->firstItem() }}
                        - {{ $sales->lastItem() }}
                        dari {{ $sales->total() }} transaksi
                    @else
                        Tidak ada transaksi ditemukan.
                    @endif
                </div>

                <div>
                    {{ $sales->links('pagination::bootstrap-5') }}
                </div>

            </div>

        </div>
    </div>
</div>

@endsection
