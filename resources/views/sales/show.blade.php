@extends('layouts.app')

@section('content')

@php
    $totalModal = $sale->details->sum(function ($detail) {
        return $detail->cost_price * $detail->quantity;
    });

    $labaKotor = $sale->total - $totalModal;

    $isAdmin = auth()->user()->role === 'admin';
    $canEditItems = $isAdmin
        && in_array($sale->status, ['selesai', 'completed'], true)
        && (float) $sale->discount == 0
        && (!$sale->hasReceiptCash() || $sale->hasEditableReceiptCash())
        && $sale->details->isNotEmpty()
        && $sale->details->every(fn ($detail) =>
            $detail->medicine_batch_id && (int) $detail->quantity > 0 && (float) $detail->discount == 0
        );
@endphp

<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1">Detail Penjualan</h4>
            <p class="text-muted mb-0">{{ $sale->invoice_number }}</p>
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

    @if($canEditItems)
        <div class="alert alert-info small">
            Edit jumlah per item atau hapus baris yang dipilih.
            Penambahan mengikuti FEFO tanggal penjualan asli. Sumber stok atau harga berbeda akan menjadi baris baru.
            @if($sale->hasEditableReceiptCash())
                Kembalian akan dihitung ulang berdasarkan uang diterima yang tercatat. Pastikan selisih tunai telah diselesaikan.
            @endif
        </div>
    @elseif($isAdmin)
        <div class="alert alert-warning small">
            Koreksi per item tidak tersedia untuk transaksi tidak aktif, data sumber stok tidak lengkap,
            atau transaksi lama dengan diskon/pembayaran.
        </div>
    @endif

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">

            <div class="row g-3">
                <div class="col-md-4">
                    <small class="text-muted">Tanggal Penjualan</small>
                    <div class="fw-bold">
                        {{ $sale->sold_at?->format('d/m/Y H:i') }}
                    </div>
                </div>

                <div class="col-md-4">
                    <small class="text-muted">Petugas</small>
                    <div class="fw-bold">
                        {{ $sale->user?->name ?? '-' }}
                    </div>
                </div>

                <div class="col-md-4">
                    <small class="text-muted">Status</small>
                    <div class="fw-bold">
                        {{ ucfirst($sale->status) }}
                    </div>
                </div>
            </div>

        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">

            <div class="table-responsive record-view">
                <table class="table align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Obat</th>
                            <th>Kedaluwarsa</th>
                            <th>Jumlah</th>
                            <th>Harga Jual</th>
                            <th>Subtotal</th>
                            @if($canEditItems)
                                <th>Aksi</th>
                            @endif
                        </tr>
                    </thead>

                    <tbody>
                        @foreach($sale->details as $detail)
                            <tr>
                                <td>{{ $detail->medicine?->name ?? '-' }}</td>
                                <td>{{ $detail->medicineBatch?->expiry_date?->format('d/m/Y') ?? '-' }}</td>
                                <td>
                                    {{ $detail->quantity }}
                                    {{ $detail->medicine?->unit }}
                                </td>
                                <td>
                                    Rp {{ number_format($detail->unit_price, 2, ',', '.') }}
                                </td>
                                <td>
                                    Rp {{ number_format($detail->line_total, 2, ',', '.') }}
                                </td>
                                @if($canEditItems)
                                    <td>
                                        <div class="d-flex flex-wrap gap-2 align-items-center">
                                            <form method="POST"
                                                  action="{{ route('sales.items.update', ['sale' => $sale, 'detail' => $detail->id]) }}"
                                                  class="d-flex gap-1 align-items-center"
                                                  data-item-edit
                                                  onsubmit="return confirm('Simpan koreksi jumlah item ini? Stok dan total penjualan akan disesuaikan.{{ $sale->hasEditableReceiptCash() ? ' Kembalian dihitung ulang; pastikan selisih tunai telah diselesaikan.' : '' }}');">
                                                @csrf
                                                @method('PUT')
                                                <input type="hidden" name="revision" value="{{ $sale->revision }}">
                                                <input type="number"
                                                       name="quantity"
                                                       value="{{ $detail->quantity }}"
                                                       min="1" max="100000" step="1"
                                                       class="form-control form-control-sm"
                                                       style="width: 85px"
                                                       aria-label="Jumlah baru {{ $detail->medicine?->name ?? 'obat' }} kedaluwarsa {{ $detail->medicineBatch?->expiry_date?->format('d/m/Y') ?? '-' }}"
                                                       required>
                                                <button type="submit" class="btn btn-sm btn-outline-warning">
                                                    <i class="bi bi-pencil-square"></i> Edit
                                                </button>
                                            </form>

                                            @if($sale->details->count() > 1)
                                                <form method="POST"
                                                      action="{{ route('sales.items.destroy', ['sale' => $sale, 'detail' => $detail->id]) }}"
                                                      class="d-inline" data-item-delete
                                                      onsubmit="return confirm('Hapus item ini? Jumlahnya akan dikembalikan ke stok asal.{{ $sale->hasEditableReceiptCash() ? ' Kembalian dihitung ulang; pastikan selisih tunai telah diselesaikan.' : '' }}');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <input type="hidden" name="revision" value="{{ $sale->revision }}">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                                        <i class="bi bi-trash"></i> Hapus
                                                    </button>
                                                </form>
                                            @else
                                                <span class="text-muted small">Item terakhir: hapus dari daftar transaksi.</span>
                                            @endif
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

        </div>
    </div>

    <div class="row g-3">

        <div class="col-md-4">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <small class="text-muted">Total Penjualan</small>
                    <h4 class="fw-bold text-success">
                        Rp {{ number_format($sale->total, 2, ',', '.') }}
                    </h4>
                </div>
            </div>
        </div>

        @if(auth()->user()->role === 'admin')

            <div class="col-md-4">
                <div class="card border-0 shadow-sm">
                    <div class="card-body">
                        <small class="text-muted">Harga Modal</small>
                        <h4 class="fw-bold">
                            Rp {{ number_format($totalModal, 2, ',', '.') }}
                        </h4>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card border-0 shadow-sm">
                    <div class="card-body">
                        <small class="text-muted">Laba Kotor</small>
                        <h4 class="fw-bold text-primary">
                            Rp {{ number_format($labaKotor, 2, ',', '.') }}
                        </h4>
                    </div>
                </div>
            </div>

        @endif

    </div>

    <div class="card border-0 shadow-sm mt-3">
        <div class="card-body row g-3">
            <div class="col-sm-6">
                <small class="text-muted">Uang diterima</small>
                <div class="fw-bold">{{ $sale->hasReceiptCash() ? 'Rp '.number_format($sale->paid_amount, 2, ',', '.') : '—' }}</div>
            </div>
            <div class="col-sm-6">
                <small class="text-muted">Kembalian</small>
                <div class="fw-bold text-success">{{ $sale->hasReceiptCash() ? 'Rp '.number_format($sale->change_amount, 2, ',', '.') : '—' }}</div>
            </div>
            @unless($sale->hasReceiptCash())
                <small class="text-muted">Nominal tunai tidak tercatat.</small>
            @endunless
        </div>
    </div>

    @if($sale->notes)
        <div class="card border-0 shadow-sm mt-3">
            <div class="card-body">
                <strong>Catatan</strong>
                <p class="mb-0">{{ $sale->notes }}</p>
            </div>
        </div>
    @endif

    <div class="mt-4 d-flex gap-2">
        <a href="{{ route('sales.create') }}" class="btn btn-success">
            <i class="bi bi-cart-plus"></i> Transaksi Baru
        </a>

        <a href="{{ route('sales.receipt', ['sale' => $sale, 'paper' => '80']) }}"
           class="btn btn-outline-secondary">
            <i class="bi bi-printer" aria-hidden="true"></i> Cetak Nota
        </a>
    </div>

</div>

@endsection
