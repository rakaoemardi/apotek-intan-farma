@extends('layouts.app')

@section('content')

<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3>Manajemen Stok Obat</h3>

        <div>
            <a href="{{ route('batches.create') }}" class="btn btn-primary">
                + Stok Masuk
            </a>

            <a href="{{ route('batches.issueForm') }}" class="btn btn-danger">
                - Stok Keluar
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">
            {{ session('success') }}
        </div>
    @endif

    <div class="row mb-4">

        <div class="col-md-3">
            <div class="card bg-primary text-white">
                <div class="card-body">
                    <h6>Total Stok</h6>
                    <h3>{{ number_format($totalStok) }}</h3>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card bg-warning">
                <div class="card-body">
                    <h6>Stok Menipis</h6>
                    <h3>{{ $stokMenipis->count() }} Obat</h3>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card bg-danger text-white">
                <div class="card-body">
                    <h6>Hampir Kedaluwarsa</h6>
                    <h3>{{ $hampirExpired->count() }} Batch</h3>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card bg-dark text-white">
                <div class="card-body">
                    <h6>Sudah Kedaluwarsa</h6>
                    <h3>{{ $sudahExpired->count() }} Batch</h3>
                </div>
            </div>
        </div>

    </div>

    @if($stokMenipis->count())
        <div class="alert alert-warning">
            <strong>Peringatan Stok Menipis!</strong>
            <ul class="mb-0">
                @foreach($stokMenipis as $medicine)
                    <li>
                        {{ $medicine->name }}
                        (Stok: {{ $medicine->batches_sum_remaining_quantity ?? 0 }},
                        Minimum: {{ $medicine->minimum_stock }})
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    @if($hampirExpired->count())
        <div class="alert alert-danger">
            <strong>Peringatan Kedaluwarsa (90 Hari):</strong>
            <ul class="mb-0">
                @foreach($hampirExpired as $batch)
                    <li>
                        {{ $batch->medicine->name ?? '-' }}
                        — Batch {{ $batch->batch_number }}
                        — {{ $batch->expiry_date->format('d-m-Y') }}
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card shadow-sm">
        <div class="card-header">
            <strong>Daftar Seluruh Stok Obat</strong>
            <form action="{{ route('batches.index') }}" method="GET"
                  class="d-flex flex-wrap align-items-center gap-2 mt-2">
                <label for="sort" class="form-label mb-0">Urutkan berdasarkan:</label>
                <select id="sort" name="sort" class="form-select form-select-sm w-auto">
                    <option value="expiry" @selected($sort === 'expiry')>Kedaluwarsa terdekat</option>
                    <option value="received_desc" @selected($sort === 'received_desc')>Tanggal masuk terbaru</option>
                    <option value="received_asc" @selected($sort === 'received_asc')>Tanggal masuk terlama</option>
                    <option value="name_asc" @selected($sort === 'name_asc')>Nama obat A–Z</option>
                    <option value="name_desc" @selected($sort === 'name_desc')>Nama obat Z–A</option>
                </select>
                <button class="btn btn-sm btn-primary" type="submit">Terapkan</button>
            </form>
        </div>

        <div class="card-body table-responsive">

            <table class="table table-bordered table-striped">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Kode Obat</th>
                        <th>Nama Obat</th>
                        <th>Batch</th>
                        <th>Stok Awal</th>
                        <th>Stok Tersisa</th>
                        <th>Tanggal Masuk</th>
                        <th>Kedaluwarsa</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>
                    @forelse($batches as $batch)
                        @php
                            $expired = $batch->expiry_date &&
                                $batch->expiry_date->lt(now()->startOfDay());

                            $nearExpired = $batch->expiry_date &&
                                !$expired &&
                                $batch->expiry_date->lte(now()->addDays(90)->endOfDay());
                        @endphp

                        <tr>
                            <td>{{ $batches->firstItem() + $loop->index }}</td>

                            <td>
                                {{ $batch->medicine->medicine_code ?? '-' }}
                            </td>

                            <td>
                                {{ $batch->medicine->name ?? '-' }}
                            </td>

                            <td>{{ $batch->batch_number }}</td>

                            <td>{{ number_format($batch->initial_quantity) }}</td>

                            <td>{{ number_format($batch->remaining_quantity) }}</td>

                            <td>
                                {{ $batch->received_date?->format('d-m-Y') ?? '-' }}
                            </td>

                            <td>
                                {{ $batch->expiry_date?->format('d-m-Y') ?? '-' }}
                            </td>

                            <td>
                                @if($expired)
                                    <span class="badge bg-dark">Kedaluwarsa</span>
                                @elseif($nearExpired)
                                    <span class="badge bg-danger">Segera Kedaluwarsa</span>
                                @elseif($batch->remaining_quantity <= 0)
                                    <span class="badge bg-secondary">Stok Habis</span>
                                @else
                                    <span class="badge bg-success">Aman</span>
                                @endif
                            </td>
                        </tr>

                    @empty
                        <tr>
                            <td colspan="9" class="text-center">
                                Belum ada data stok obat.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>

            {{ $batches->links() }}

        </div>
    </div>

</div>

@endsection