@extends('layouts.app')

@section('content')

<div class="container">

    <div class="card shadow-sm">

        <div class="card-header">
            <h4>Pengeluaran Stok Obat (FEFO)</h4>
        </div>

        <div class="card-body">

            @if($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="alert alert-info">
                Sistem akan mengambil stok dari batch dengan tanggal
                kedaluwarsa paling dekat terlebih dahulu.
            </div>

            <form action="{{ route('batches.issue') }}" method="POST">
                @csrf

                <div class="mb-3">
                    <label class="form-label">Pilih Obat</label>

                    <select name="medicine_id" class="form-select" required>
                        <option value="">-- Pilih Obat --</option>

                        @foreach($medicines as $medicine)
                            <option value="{{ $medicine->id }}">
                                {{ $medicine->medicine_code }} -
                                {{ $medicine->name }}
                            </option>
                        @endforeach

                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label">Jumlah Pengeluaran</label>

                    <input type="number"
                           name="quantity"
                           class="form-control"
                           min="1"
                           required>
                </div>

                <button class="btn btn-danger">
                    Proses Stok Keluar
                </button>

                <a href="{{ route('batches.index') }}" class="btn btn-secondary">
                    Kembali
                </a>

            </form>

        </div>
    </div>

</div>

@endsection