@extends('layouts.app')

@section('title', 'Tambah Obat')

@section('content')

<div class="container-fluid">

    <div class="mb-4">
        <h3 class="fw-bold">Tambah Obat</h3>
        <p class="text-muted">Masukkan informasi obat baru</p>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body">

            <form action="{{ route('medicines.store') }}" method="POST">
                @csrf

                <div class="row">

                 <div class="mb-3">
                    <label class="form-label">Kode Obat</label>
                     <input type="text"
                        class="form-control"
                        value="Otomatis oleh sistem"
                        readonly>
                    <small class="text-muted">
                        Kode obat akan dibuat otomatis ketika data disimpan.
                    </small>
                </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label">Kategori Obat</label>
                        <select name="category_id" class="form-select">
                            <option value="">Pilih Kategori</option>

                            @foreach($categories as $category)
                                <option value="{{ $category->id }}"
                                    {{ old('category_id') == $category->id ? 'selected' : '' }}>
                                    {{ $category->name }}
                                </option>
                            @endforeach

                        </select>
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label">Nama Obat</label>
                        <input type="text" name="name"
                               class="form-control"
                               value="{{ old('name') }}" required>
                    </div>

                    @if($barcodeReady)
                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="medicineBarcode">Barcode produk (opsional)</label>
                        <input type="text" id="medicineBarcode" name="barcode" autocomplete="off"
                               class="form-control" maxlength="100" value="{{ old('barcode') }}">
                        <small class="text-muted">Ketik atau gunakan scanner USB/Bluetooth. Nol di awal dipertahankan.</small>
                    </div>
                    @else
                        <div class="col-12 mb-3"><small class="text-muted">Barcode produk tersedia setelah migrasi fitur.</small></div>
                    @endif

                    <div class="col-md-6 mb-3">
                        <label class="form-label">Nama Generik</label>
                        <input type="text" name="generic_name"
                               class="form-control"
                               value="{{ old('generic_name') }}">
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label">Satuan</label>
                        <select name="unit" class="form-select" required>
                            <option value="">Pilih Satuan</option>
                            <option value="Tablet">Tablet</option>
                            <option value="Kapsul">Kapsul</option>
                            <option value="Strip">Strip</option>
                            <option value="Botol">Botol</option>
                            <option value="Tube">Tube</option>
                            <option value="Box">Box</option>
                            <option value="Pcs">Pcs</option>
                        </select>
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label">Harga Beli (Rp)</label>
                        <input type="number" name="purchase_price"
                               class="form-control"
                               min="0" value="{{ old('purchase_price') }}" required>
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label">Harga Jual (Rp)</label>
                        <input type="number" name="selling_price"
                               class="form-control"
                               min="0" value="{{ old('selling_price') }}" required>
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label">Stok Minimum</label>
                        <input type="number" name="minimum_stock"
                               class="form-control"
                               min="0" value="{{ old('minimum_stock', 5) }}" required>
                    </div>

                    <div class="col-12 mb-3">
                        <label class="form-label">Keterangan</label>
                        <textarea name="description"
                                  class="form-control"
                                  rows="3">{{ old('description') }}</textarea>
                    </div>

                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-save"></i> Simpan Obat
                    </button>

                    <a href="{{ route('medicines.index') }}"
                       class="btn btn-secondary">
                        Kembali
                    </a>
                </div>

            </form>

        </div>
    </div>

</div>

@endsection

@push('scripts')
<script>
document.getElementById('medicineBarcode')?.addEventListener('keydown', event => {
    if (event.key === 'Enter') event.preventDefault();
});
</script>
@endpush
