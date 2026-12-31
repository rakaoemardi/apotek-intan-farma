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

                    <select name="medicine_id"
                            id="medicine_id"
                            class="form-select"
                            required>

                        <option value="">-- Pilih Obat --</option>

                        @foreach ($medicines as $medicine)
                            <option value="{{ $medicine->id }}"
                                    data-purchase-price="{{ $medicine->purchase_price }}"
                                    data-selling-price="{{ $medicine->selling_price }}"
                                    @selected(old('medicine_id') == $medicine->id)>
                                {{ $medicine->name }}
                            </option>
                        @endforeach

                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label">Nomor Batch</label>
                    <input type="text"
                           class="form-control"
                           value="Otomatis"
                           readonly>
                    <small class="text-muted">
                        Nomor batch dibuat otomatis berdasarkan obat yang dipilih.
                    </small>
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
                    <label class="form-label">Harga Beli (Rp)</label>

                    <input type="number"
                        name="purchase_price"
                        id="purchase_price"
                        class="form-control"
                        value="{{ old('purchase_price') }}"
                        min="0"
                        step="0.01"
                        required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Harga Jual (Rp)</label>

                    <input type="number"
                        name="selling_price"
                        id="selling_price"
                        class="form-control"
                        value="{{ old('selling_price') }}"
                        min="0"
                        step="0.01"
                        required>

                    <small class="text-muted">
                        Perubahan harga akan memperbarui master data obat
                        setelah stok masuk berhasil disimpan.
                    </small>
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
<script>
document.addEventListener('DOMContentLoaded', function () {

    const medicine = document.getElementById('medicine_id');
    const purchase = document.getElementById('purchase_price');
    const selling = document.getElementById('selling_price');

    function fillPrices(force = false) {

        const selected = medicine.options[medicine.selectedIndex];

        if (force || purchase.value === '') {
            purchase.value = selected?.dataset.purchasePrice ?? '';
        }

        if (force || selling.value === '') {
            selling.value = selected?.dataset.sellingPrice ?? '';
        }
    }

    medicine.addEventListener('change', function () {
        fillPrices(true);
    });

    fillPrices();

});
</script>

@endsection