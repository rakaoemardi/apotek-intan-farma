@extends('layouts.app')

@push('styles')
<style>
    .cart-quantity-control { display: flex; align-items: center; gap: 4px; }
    .cart-quantity-control .form-control { min-width: 68px; width: 80px; text-align: center; }
    .cart-quantity-control .btn { min-width: 40px; }
    #saleCart { scroll-margin-top: 80px; }
    @media (max-width: 991.98px) {
        #searchMedicine { scroll-margin-top: 80px; }
        .sale-product-toolbar {
            position: sticky;
            top: 64px;
            z-index: 5;
            background: #fff;
            padding: 8px 0;
            border-bottom: 1px solid #edf0ef;
        }
        .main-content .sale-products > .sale-product-table { min-width: 0; width: 100%; }
        .sale-product-table, .sale-product-table tbody { display: block; }
        .sale-product-table thead {
            position: absolute;
            width: 1px;
            height: 1px;
            overflow: hidden;
            clip-path: inset(50%);
            white-space: nowrap;
        }
        .sale-product-table .medicine-row {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            gap: 4px 12px;
            padding: 12px 2px;
            border-bottom: 1px solid #e5ebe8;
        }
        .sale-product-table .medicine-row[hidden] { display: none !important; }
        .sale-product-table .medicine-row td { padding: 0; border: 0; background: transparent; }
        .sale-product-table .medicine-row td:first-child { grid-column: 1 / -1; overflow-wrap: anywhere; }
        .sale-product-table .medicine-row td:nth-child(2),
        .sale-product-table .medicine-row td:nth-child(3) { grid-column: 1; font-size: .87rem; }
        .sale-product-table .medicine-row td:last-child { grid-column: 2; grid-row: 2 / span 2; align-self: center; }
        .sale-product-table .medicine-row td:last-child .btn { min-height: 44px; }
        .cart-quantity-control .btn { min-width: 44px; }
        .cart-quantity-control .form-control { width: 76px; }
        .cart-line-controls { flex-wrap: wrap; }
    }
</style>
@endpush

@section('title', isset($sale) ? 'Edit Transaksi' : 'Transaksi Baru')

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

                        <h5 class="mb-2">Pilih Obat</h5>

                        <div class="border rounded p-3 mb-3">
                            <label for="scanBarcode" class="form-label"><i class="bi bi-upc-scan" aria-hidden="true"></i> Scan barcode</label>
                            <div class="input-group mb-2">
                                <input type="text" id="scanBarcode" class="form-control" autocomplete="off"
                                       maxlength="100" placeholder="Barcode atau kode obat">
                                <button type="button" class="btn btn-success" id="addBarcode">Tambah</button>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="openBarcodeCamera">
                                <i class="bi bi-camera" aria-hidden="true"></i> Gunakan kamera
                            </button>
                            <div id="barcodeCameraPanel" class="mt-2" hidden>
                                <video id="barcodeVideo" autoplay muted playsinline class="w-100 rounded" style="max-height:240px;object-fit:contain;background:#111"></video>
                                <button type="button" class="btn btn-outline-secondary btn-sm mt-2" id="closeBarcodeCamera">Tutup kamera</button>
                            </div>
                            <p class="small mt-2 mb-0 text-muted" id="barcodeStatus" role="status" aria-live="polite">Ketik kode, atau arahkan scanner USB/Bluetooth ke kolom lalu tekan Enter.</p>
                        </div>
                        <div class="sale-product-toolbar">
                            <input type="search"
                                   id="searchMedicine"
                                   autocomplete="off"
                                   class="form-control mb-2"
                                   aria-label="Cari obat"
                                   placeholder="Cari nama atau kode obat...">
                            <p class="sale-search-result" id="medicineSearchResult" role="status" aria-live="polite"></p>
                            <a href="#saleCart" class="btn btn-outline-success w-100 d-lg-none">
                                <i class="bi bi-cart" aria-hidden="true"></i>
                                Lihat Keranjang (<span id="mobileCartCount" aria-live="polite">0</span>)
                            </a>
                        </div>

                        <div class="table-responsive sale-products">
                            <table class="table align-middle sale-product-table">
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
                                                    @if($medicine->barcode) · {{ $medicine->barcode }} @endif
                                                </small>
                                            </td>
                                            <td><span class="d-lg-none text-muted" aria-hidden="true">Satuan: </span>{{ $medicine->unit }}</td>
                                            <td><span class="d-lg-none text-muted" aria-hidden="true">Tersedia: </span>{{ $medicine->available_stock }}</td>
                                            <td>
                                                <button type="button"
                                                        class="btn btn-sm btn-success add-medicine"
                                                        data-id="{{ $medicine->id }}"
                                                        data-name="{{ $medicine->name }}"
                                                        data-code="{{ $medicine->medicine_code }}"
                                                        data-barcode="{{ $medicine->barcode ?? '' }}"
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

            <div class="col-lg-4" id="saleCart" tabindex="-1">
                <div class="card border-0 shadow-sm">
                    <div class="card-body">

                        <h5 class="mb-3">
                            <i class="bi bi-cart"></i> Keranjang
                        </h5>
                        <a href="#searchMedicine" class="btn btn-outline-secondary d-lg-none w-100 mb-3"><i class="bi bi-arrow-up" aria-hidden="true"></i> Kembali ke pilihan obat</a>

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
                                Pengurangan dikembalikan ke stok asal; tambahan memakai FEFO yang valid pada tanggal penjualan.
                                Harga jumlah lama tidak berubah. Tambahan memakai harga stok saat ini.
                            @else
                                Harga dan total penjualan dihitung oleh sistem berdasarkan stok FEFO yang digunakan.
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
            group.className = 'd-flex gap-2 cart-line-controls align-items-center';

            const qty = document.createElement('input');
            qty.type = 'number';
            qty.className = 'form-control';
            qty.name = `items[${index}][quantity]`;
            qty.min = 1;
            qty.max = Math.min(item.stock, 100000);
            qty.step = 1;
            qty.required = true;
            qty.inputMode = 'numeric';
            qty.setAttribute('aria-label', 'Jumlah ' + item.name);
            qty.value = item.quantity;

            const stepper = document.createElement('div');
            stepper.className = 'cart-quantity-control';

            function stepButton(label, symbol, delta) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'btn btn-outline-secondary';
                button.setAttribute('aria-label', label + ' ' + item.name);
                button.textContent = symbol;
                button.addEventListener('click', function () {
                    const current = Number(qty.value) || 1;
                    item.quantity = Math.min(Number(qty.max), Math.max(1, Math.trunc(current + delta)));
                    qty.value = item.quantity;
                    updateStepButtons();
                });
                return button;
            }
            const minus = stepButton('Kurangi jumlah', '−', -1);
            const plus = stepButton('Tambah jumlah', '+', 1);
            function updateStepButtons() {
                const current = Number(qty.value);
                minus.disabled = current <= 1;
                plus.disabled = current >= Number(qty.max);
            }

            qty.addEventListener('input', function () {
                item.quantity = this.value;
                updateStepButtons();
            });
            stepper.append(minus, qty, plus);
            updateStepButtons();

            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'btn btn-outline-danger';
            remove.textContent = 'Hapus';

            remove.addEventListener('click', function () {
                cart.delete(id);
                renderCart();
            });

            group.append(stepper, remove);
            row.append(name, stock, hidden, group);
            cartItems.appendChild(row);

            index++;
        });

        document.getElementById('totalItems').textContent = cart.size;
        document.getElementById('mobileCartCount').textContent = cart.size;
        emptyCart.hidden = cart.size > 0;
        submitSale.disabled = cart.size === 0;
    }

    const products = new Map();

    document.querySelectorAll('.add-medicine').forEach(function (button) {

        const id = button.dataset.id;

        products.set(id, {
            name: button.dataset.name,
            unit: button.dataset.unit,
            code: button.dataset.code,
            barcode: button.dataset.barcode,
            stock: Number(button.dataset.stock)
        });

        button.addEventListener('click', function () {
            const result = addToCart(id);
            if (!result.ok) document.getElementById('barcodeStatus').textContent = result.message;
        });
    });

    function addToCart(id) {
        const product = products.get(id);
        if (!product || product.stock < 1) return {ok: false, message: 'Stok obat tidak tersedia.'};
        if (cart.has(id)) {
            const item = cart.get(id);
            if ((Number(item.quantity) || 0) >= Math.min(item.stock, 100000)) {
                return {ok: false, message: 'Jumlah maksimum stok sudah ada di keranjang.'};
            }
            item.quantity = Math.min((Number(item.quantity) || 0) + 1, item.stock, 100000);
        } else {
            if (cart.size >= 100) return {ok: false, message: 'Maksimal 100 jenis produk.'};
            cart.set(id, {...product, quantity: 1});
        }
        renderCart();
        return {ok: true, message: product.name + ' ditambahkan ke keranjang.'};
    }

    const scanInput = document.getElementById('scanBarcode');
    const barcodeStatus = document.getElementById('barcodeStatus');
    function scanBarcode(raw) {
        const value = String(raw).trim();
        if (!value) { barcodeStatus.textContent = 'Masukkan barcode atau kode obat.'; return false; }
        const matches = [...products.entries()].filter(([, product]) => product.barcode === value || product.code === value);
        if (matches.length !== 1) {
            barcodeStatus.textContent = matches.length > 1
                ? 'Kode cocok dengan beberapa obat. Pilih produk secara manual.'
                : 'Barcode tidak ditemukan atau stok tidak tersedia.';
            return false;
        }
        const result = addToCart(matches[0][0]);
        barcodeStatus.textContent = result.message;
        if (result.ok) scanInput.value = '';
        return result.ok;
    }
    document.getElementById('addBarcode').addEventListener('click', () => scanBarcode(scanInput.value));
    scanInput.addEventListener('keydown', event => {
        if (event.key === 'Enter') { event.preventDefault(); scanBarcode(scanInput.value); }
    });
    document.getElementById('barcodeVideo').addEventListener('barcode-detected', event => scanBarcode(event.detail));
    document.getElementById('searchMedicine').addEventListener('keydown', event => {
        if (event.key === 'Enter') event.preventDefault();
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

            const keyword = this.value.trim().toLowerCase();
            let matches = 0;

            document.querySelectorAll('.medicine-row')
                .forEach(function (row) {
                    row.hidden = !row.textContent.toLowerCase().includes(keyword);
                    if (!row.hidden) matches++;
                });
            document.getElementById('medicineSearchResult').textContent = keyword
                ? (matches ? matches + ' obat ditemukan.' : 'Tidak ada obat yang cocok.')
                : '';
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


@push('scripts')
<script src="{{ asset('js/apotek-barcode.js') }}" defer></script>
@endpush
