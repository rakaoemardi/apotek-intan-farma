@extends('layouts.app')

@section('content')

<div class="container">

    <div class="card shadow-sm">

        <div class="card-header">
            <h4>Tambah Stok Masuk Obat</h4>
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

            <form action="{{ route('batches.store') }}" method="POST">
                @csrf

                <div class="mb-3">
                    <label class="form-label">Pilih Obat</label>

                    <select name="medicine_id" class="form-select" required>
                        <option value="">-- Pilih Obat --</option>

                        @foreach($medicines as $medicine)
                            <option value="{{ $medicine->id }}"
                                {{ old('medicine_id') == $medicine->id ? 'selected' : '' }}>
                                {{ $medicine->medicine_code }} -
                                {{ $medicine->name }}
                            </option>
                        @endforeach

                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label">Nomor Batch</label>
                    <input type="text"
                           name="batch_number"
                           class="form-control"
                           value="{{ old('batch_number') }}"
                           required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Tanggal Stok Masuk</label>
                    <input type="date"
                           name="received_date"
                           class="form-control"
                           value="{{ old('received_date', date('Y-m-d')) }}"
                           required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Tanggal Kedaluwarsa</label>
                    <input type="date"
                           name="expiry_date"
                           class="form-control"
                           value="{{ old('expiry_date') }}"
                           required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Jumlah Stok Masuk</label>
                    <input type="number"
                           name="initial_quantity"
                           class="form-control"
                           min="1"
                           value="{{ old('initial_quantity') }}"
                           required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Harga Beli</label>
                    <input type="number"
                           name="purchase_price"
                           class="form-control"
                           min="0"
                           value="{{ old('purchase_price', 0) }}"
                           required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Harga Jual</label>
                    <input type="number"
                           name="selling_price"
                           class="form-control"
                           min="0"
                           value="{{ old('selling_price', 0) }}"
                           required>
                </div>

                <button class="btn btn-primary">
                    Simpan Stok
                </button>

                <a href="{{ route('batches.index') }}" class="btn btn-secondary">
                    Kembali
                </a>

            </form>

        </div>
    </div>

</div>

@endsection