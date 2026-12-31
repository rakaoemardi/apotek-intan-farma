@extends('layouts.app')

@section('title', 'Data Obat')

@section('content')

<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold">Data Obat</h3>
            <p class="text-muted">Manajemen data obat Apotek Intan Farma</p>
        </div>

        <a href="{{ route('medicines.create') }}" class="btn btn-success">
            <i class="bi bi-plus-circle"></i> Tambah Obat
        </a>
    </div>

    @if($errors->any())
        <div class="alert alert-danger">
            @foreach($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="card border-0 shadow-sm">
        <div class="card-body">

            <form method="GET" action="{{ route('medicines.index') }}" class="mb-3">
                <div class="input-group">
                    <input
                        type="text"
                        name="search"
                        class="form-control"
                        placeholder="Cari kode, barcode atau nama obat..."
                        value="{{ request('search') }}"
                    >

                    <button class="btn btn-success">
                        <i class="bi bi-search"></i> Cari
                    </button>

                    <a href="{{ route('medicines.index') }}" class="btn btn-secondary">
                        Reset
                    </a>
                </div>
            </form>

            <div class="table-responsive record-view">
                <table class="table table-hover align-middle">

                    <thead class="table-success">
                        <tr>
                            <th>No</th>
                            <th>Kode Obat</th>
                            <th>Nama Obat</th>
                            <th>Kategori</th>
                            <th>Satuan</th>
                            <th>Harga Beli</th>
                            <th>Harga Jual</th>
                            <th>Stok Minimum</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>

                    <tbody>

                        @forelse($medicines as $medicine)

                        <tr>
                            <td>{{ $medicines->firstItem() + $loop->index }}</td>

                            <td>
                                <span class="badge bg-secondary">
                                    {{ $medicine->medicine_code }}
                                </span>
                                @if($barcodeReady && $medicine->barcode)
                                    <small class="d-block mt-1 text-muted"><i class="bi bi-upc-scan" aria-hidden="true"></i> {{ $medicine->barcode }}</small>
                                @endif
                            </td>

                            <td>
                                <strong>{{ $medicine->name }}</strong>
                                <br>
                                <small class="text-muted">
                                    {{ $medicine->generic_name }}
                                </small>
                            </td>

                            <td>
                                {{ $medicine->category->name ?? '-' }}
                            </td>

                            <td>{{ $medicine->unit }}</td>

                            <td>
                                Rp {{ number_format($medicine->purchase_price, 0, ',', '.') }}
                            </td>

                            <td>
                                Rp {{ number_format($medicine->selling_price, 0, ',', '.') }}
                            </td>

                            <td>{{ $medicine->minimum_stock }}</td>

                            <td>
                                @if($medicine->is_active)
                                    <span class="badge bg-success">Aktif</span>
                                @else
                                    <span class="badge bg-danger">Nonaktif</span>
                                @endif
                            </td>

                            <td>
                                <div class="d-flex gap-1">

                                    <a href="{{ route('medicines.edit', $medicine->id) }}"
                                       class="btn btn-warning btn-sm" aria-label="Edit">
                                        <i class="bi bi-pencil"></i>
                                    </a>

                                    <form action="{{ route('medicines.destroy', $medicine->id) }}"
                                          method="POST"
                                          onsubmit="return confirm('Yakin ingin menghapus obat ini?')">

                                        @csrf
                                        @method('DELETE')

                                        <button type="submit" class="btn btn-danger btn-sm" aria-label="Hapus">
                                            <i class="bi bi-trash"></i>
                                        </button>

                                    </form>

                                </div>
                            </td>
                        </tr>

                        @empty

                        <tr>
                            <td colspan="10" class="text-center text-muted py-4">
                                Belum ada data obat.
                            </td>
                        </tr>

                        @endforelse

                    </tbody>

                </table>
            </div>

            <div class="mt-3">
                {{ $medicines->links() }}
            </div>

        </div>
    </div>

</div>

@endsection