@extends('layouts.app')

@section('title', 'Edit Obat')

@section('content')

<div class="container-fluid">

    <div class="mb-4">
        <h3 class="fw-bold">Edit Data Obat</h3>
        <p class="text-muted">Perbarui informasi obat Apotek Intan Farma</p>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body">

            <form action="{{ route('medicines.update', $medicine->id) }}"
                  method="POST">

                @csrf
                @method('PUT')

                <div class="row">

                 <div class="mb-3">
                    <label class="form-label">Kode Obat</label>
                    <input type="text"
                        class="form-control"
                        value="{{ $medicine->medicine_code }}"
                        readonly>
                </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label">Kategori</label>
                        <select name="category_id" class="form-select">

                            <option value="">Pilih Kategori</option>

                            @foreach($categories as $category)
                                <option value="{{ $category->id }}"
                                    {{ old('category_id', $medicine->category_id) == $category->id ? 'selected' : '' }}>
                                    {{ $category->name }}
                                </option>
                            @endforeach

                        </select>
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label">Nama Obat</label>
                        <input type="text" name="name"
                               class="form-control"
                               value="{{ old('name', $medicine->name) }}"
                               required>
                    </div>

                    @if($barcodeReady)
                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="medicineBarcode">Barcode produk (opsional)</label>
                        <input type="text" id="medicineBarcode" name="barcode" autocomplete="off"
                               class="form-control" maxlength="100" value="{{ old('barcode', $medicine->barcode) }}">
                        <small class="text-muted">Ketik atau gunakan scanner USB/Bluetooth. Nol di awal dipertahankan.</small>
                    </div>
                    @else
                        <div class="col-12 mb-3"><small class="text-muted">Barcode produk tersedia setelah migrasi fitur.</small></div>
                    @endif

                    <div class="col-md-6 mb-3">
                        <label class="form-label">Nama Generik</label>
                        <input type="text" name="generic_name"
                               class="form-control"
                               value="{{ old('generic_name', $medicine->generic_name) }}">
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label">Satuan</label>
                        <select name="unit" class="form-select" required>

                            @foreach(['Tablet','Kapsul','Strip','Botol','Tube','Box','Pcs'] as $unit)
                                <option value="{{ $unit }}"
                                    {{ old('unit', $medicine->unit) == $unit ? 'selected' : '' }}>
                                    {{ $unit }}
                                </option>
                            @endforeach

                        </select>
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label">Harga Beli (Rp)</label>
                        <input type="number" name="purchase_price"
                               class="form-control"
                               value="{{ old('purchase_price', $medicine->purchase_price) }}"
                               min="0" required>
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label">Harga Jual (Rp)</label>
                        <input type="number" name="selling_price"
                               class="form-control"
                               value="{{ old('selling_price', $medicine->selling_price) }}"
                               min="0" required>
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label">Stok Minimum</label>
                        <input type="number" name="minimum_stock"
                               class="form-control"
                               value="{{ old('minimum_stock', $medicine->minimum_stock) }}"
                               min="0" required>
                    </div>

                    <div class="col-12 mb-3">
                        <label class="form-label">Keterangan</label>
                        <textarea name="description"
                                  class="form-control"
                                  rows="3">{{ old('description', $medicine->description) }}</textarea>
                    </div>

                </div>

                <div class="d-flex gap-2">

                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-save"></i> Update Obat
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
