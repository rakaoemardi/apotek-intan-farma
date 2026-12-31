@extends('layouts.app')

@section('content')

@php($isEditing = isset($sale))

<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1">{{ $isEditing ? "Edit Transaksi" : "Transaksi Baru" }}</h4>
            <p class="text-muted mb-0">
                {{ $isEditing ? $sale->invoice_number . " | Koreksi jumlah berdasarkan batch" : "Penjualan obat menggunakan metode FEFO" }}
            </p>
        </div>

        <a href="{{ route('sales.index') }}"
           class="btn btn-outline-secondary">
            Kembali
        </a>
    </div>

    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ $isEditing ? route('sales.update', $sale) : route('sales.store') }}" method="POST" id="saleForm">
        @csrf
        @if($isEditing)
            @method('PUT')
            <input type="hidden" name="revision" value="{{ old('revision', $sale->revision) }}">
        @endif

        <div class="row g-3">

            <div class="col-lg-8">
                <div class="card border-0 shadow-sm">
                    <div class="card-body">

                        <h5 class="mb-3">Pilih Obat</h5>

                        <input type="search"
                               id="searchMedicine"
                               class="form-control mb-3"
                               placeholder="Cari nama atau kode obat...">

                        <div class="table-responsive">
                            <table class="table align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Produk</th>
                                        <th>Satuan</th>
                                        <th>{{ $isEditing ? "Maks. jumlah koreksi" : "Stok Tersedia" }}</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>

                                <tbody id="medicineList">
                                    @forelse($medicines as $medicine)
                                        <tr class="medicine-row">
                                            <td>
                                                <strong>{{ $medicine->name }}</strong>
                                                <br>
                                                <small class="text-muted">
                                                    {{ $medicine->medicine_code }}
                                                </small>
                                            </td>
                                            <td>{{ $medicine->unit }}</td>
                                            <td>{{ $medicine->available_stock }}</td>
                                            <td>
                                                <button type="button"
                                                        class="btn btn-sm btn-success add-medicine"
                                                        data-id="{{ $medicine->id }}"
                                                        data-name="{{ $medicine->name }}"
                                                        data-unit="{{ $medicine->unit }}"
                                                        data-stock="{{ $medicine->available_stock }}">
                                                    <i class="bi bi-plus-lg"></i> Tambah
                                                </button>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="text-center text-muted">
                                                Tidak ada stok yang layak dijual.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card border-0 shadow-sm">
                    <div class="card-body">

                        <h5 class="mb-3">
                            <i class="bi bi-cart"></i> Keranjang
                        </h5>

                        <div id="cartItems"></div>

                        <p id="emptyCart" class="text-muted text-center py-3">
                            Keranjang masih kosong.
                        </p>

                        <hr>

                        <div class="d-flex justify-content-between mb-3">
                            <span>Jenis produk</span>
                            <strong id="totalItems">0</strong>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Catatan</label>
                            <textarea name="notes"
                                      class="form-control"
                                      rows="3"
                                      maxlength="1000"
                                      placeholder="Opsional">{{ old('notes', $isEditing ? $sale->notes : null) }}</textarea>
                        </div>

                        <div class="alert alert-info small">
                            @if($isEditing)
                                Jumlah lama sudah termasuk dalam batas koreksi.
                                Pengurangan dikembalikan ke batch asal; tambahan memakai FEFO yang valid pada tanggal penjualan.
                                Harga jumlah lama tidak berubah. Tambahan memakai harga batch saat ini.
                            @else
                                Harga dan total penjualan dihitung oleh sistem berdasarkan batch FEFO yang digunakan.
                            @endif
                        </div>

                        <button type="submit"
                                id="submitSale"
                                class="btn btn-success w-100"
                                disabled>
                            <i class="bi bi-check-circle"></i>
                            {{ $isEditing ? "Simpan Perubahan" : "Simpan Penjualan" }}
                        </button>

                    </div>
                </div>
            </div>

        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const cart = new Map();
    const cartItems = document.getElementById('cartItems');
    const submitSale = document.getElementById('submitSale');
    const emptyCart = document.getElementById('emptyCart');

    function renderCart() {
        cartItems.replaceChildren();

        let index = 0;

        cart.forEach(function (item, id) {

            const row = document.createElement('div');
            row.className = 'border rounded p-2 mb-2';

            const name = document.createElement('strong');
            name.textContent = item.name;

            const stock = document.createElement('small');
            stock.className = 'd-block text-muted mb-2';
            stock.textContent = 'Stok: ' + item.stock + ' ' + item.unit;

            const hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = `items[${index}][medicine_id]`;
            hidden.value = id;

            const group = document.createElement('div');
            group.className = 'd-flex gap-2';

            const qty = document.createElement('input');
            qty.type = 'number';
            qty.className = 'form-control';
            qty.name = `items[${index}][quantity]`;
            qty.min = 1;
            qty.max = Math.min(item.stock, 100000);
            qty.step = 1;
            qty.required = true;
            qty.value = item.quantity;

            qty.addEventListener('input', function () {
                item.quantity = this.value;
            });

            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'btn btn-outline-danger';
            remove.textContent = 'Hapus';

            remove.addEventListener('click', function () {
                cart.delete(id);
                renderCart();
            });

            group.append(qty, remove);
            row.append(name, stock, hidden, group);
            cartItems.appendChild(row);

            index++;
        });

        document.getElementById('totalItems').textContent = cart.size;
        emptyCart.hidden = cart.size > 0;
        submitSale.disabled = cart.size === 0;
    }

    const products = new Map();

    document.querySelectorAll('.add-medicine').forEach(function (button) {

        const id = button.dataset.id;

        products.set(id, {
            name: button.dataset.name,
            unit: button.dataset.unit,
            stock: Number(button.dataset.stock)
        });

        button.addEventListener('click', function () {

            const product = products.get(id);

            if (cart.has(id)) {
                const item = cart.get(id);

                item.quantity = Math.min(
                    (Number(item.quantity) || 0) + 1,
                    item.stock,
                    100000
                );
            } else {
                if (cart.size >= 100) {
                    alert('Maksimal 100 jenis produk.');
                    return;
                }

                cart.set(id, {
                    ...product,
                    quantity: 1
                });
            }

            renderCart();
        });
    });

    const previousItems = @json(old('items', $initialItems ?? []));

    Object.values(previousItems || {}).forEach(function (item) {
        if (!item) return;

        const id = String(item.medicine_id);
        const product = products.get(id);

        if (product && cart.size < 100) {
            cart.set(id, {
                ...product,
                quantity: Number(item.quantity) || 1
            });
        }
    });

    renderCart();

    document.getElementById('searchMedicine')
        .addEventListener('input', function () {

            const keyword = this.value.toLowerCase();

            document.querySelectorAll('.medicine-row')
                .forEach(function (row) {
                    row.hidden = !row.textContent
                        .toLowerCase()
                        .includes(keyword);
                });
        });

    document.getElementById('saleForm')
        .addEventListener('submit', function (event) {

            if (cart.size === 0) {
                event.preventDefault();
                return;
            }

            if (!confirm(@json($isEditing ? 'Simpan perubahan dan sesuaikan stok obat?' : 'Simpan transaksi dan kurangi stok obat?'))) {
                event.preventDefault();
                return;
            }

            submitSale.disabled = true;
            submitSale.textContent = 'Menyimpan...';
        });
});
</script>

@endsection
