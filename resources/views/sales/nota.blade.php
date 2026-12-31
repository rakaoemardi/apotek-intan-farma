@php
    $rupiah = static function ($amount): string {
        $number = (float) $amount;
        $decimals = floor($number) === $number ? 0 : 2;

        return 'Rp '.number_format($number, $decimals, ',', '.');
    };
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Nota {{ $sale->invoice_number }} - Apotek Intan Farma</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            background: #f4f7fb;
            color: #18221e;
            font: 13px/1.4 system-ui, sans-serif;
        }
        .actions {
            display: flex;
            justify-content: center;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            padding: 20px 12px 0;
        }
        .actions a { color: #086046; }
        .actions .paper-option {
            padding: 7px 10px;
            border: 1px solid #087f5b;
            border-radius: 6px;
            text-decoration: none;
        }
        .actions [aria-current="page"] { background: #087f5b; color: white; }
        .actions button { font: inherit; }
        .print-help { text-align: center; padding: 0 12px; }
        .actions button {
            border: 0;
            border-radius: 6px;
            padding: 9px 14px;
            background: #087f5b;
            color: white;
            cursor: pointer;
        }
        body { --receipt-width: 72mm; }
        body[data-paper="58"] { --receipt-width: 48mm; font-size: 11px; }
        .receipt {
            width: min(calc(100% - 24px), var(--receipt-width));
            margin: 12px auto 24px;
            padding: 3mm;
            background: white;
            border: 1px solid #dce4df;
            overflow-wrap: anywhere;
        }
        header { text-align: center; margin-bottom: 12px; }
        h1 { font-size: 18px; margin: 0; }
        header p { margin: 2px 0 0; }
        dl { margin: 0; }
        dt, dd { margin: 0; }
        dd { text-align: right; }
        .pair { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 8px; }
        .details, .totals { padding: 8px 0; border-top: 1px dashed #68736e; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th, td { padding: 5px 0; text-align: left; vertical-align: top; }
        th { border-top: 1px dashed #68736e; border-bottom: 1px dashed #68736e; }
        th:last-child, td:last-child { padding-left: 8px; text-align: right; }
        th:last-child { width: 42%; }
        .item-info { display: block; font-size: 11px; }
        .amount { font-variant-numeric: tabular-nums; }
        .total { margin: 4px 0; font-size: 1.15em; font-weight: 700; }
        .thanks { text-align: center; border-top: 1px dashed #68736e; padding-top: 8px; }

        /* Roll width and length are selected in the printer driver. */
        @page { size: auto; margin: 0; }
        @media print {
            html, body { margin: 0; padding: 0; background: white; color: black; }
            body { font-size: 12px; }
            body[data-paper="58"] { font-size: 10px; }
            .actions, .print-help { display: none !important; }
            .receipt { width: 100%; max-width: var(--receipt-width); margin: 0 auto; padding: 0; border: 0; }
            .receipt h1 { font-size: 15px; }
            .item-info { font-size: 10px; }
            tr, .totals { break-inside: avoid; page-break-inside: avoid; }
            thead { display: table-header-group; }
        }
    </style>
</head>
<body data-paper="{{ $paper }}">
    <nav class="actions" aria-label="Aksi nota">
        <a href="{{ route('sales.show', $sale) }}">Kembali ke detail</a>
        <a class="paper-option" href="{{ route('sales.receipt', ['sale' => $sale, 'paper' => '58']) }}"
           @if($paper === '58') aria-current="page" @endif>58 mm</a>
        <a class="paper-option" href="{{ route('sales.receipt', ['sale' => $sale, 'paper' => '80']) }}"
           @if($paper === '80') aria-current="page" @endif>80 mm</a>
        <button type="button" id="print-receipt">Cetak Nota</button>
    </nav>
    <p class="print-help">Pilih kertas {{ $paper }} mm pada printer, skala 100%, tanpa header/footer.</p>

    <main class="receipt">
        <header>
            <h1>Apotek Intan Farma</h1>
            <p>Nota Penjualan</p>
        </header>

        <dl class="details">
            <div class="pair"><dt>No. nota</dt><dd>{{ $sale->invoice_number }}</dd></div>
            <div class="pair"><dt>Tanggal</dt><dd>{{ $sale->sold_at?->format('d/m/Y H:i') ?? '—' }}</dd></div>
            <div class="pair"><dt>Kasir</dt><dd>{{ $sale->user?->name ?? '—' }}</dd></div>
            <div class="pair"><dt>Status</dt><dd>{{ ucfirst($sale->status ?? '—') }}</dd></div>
        </dl>

        <table aria-label="Rincian obat">
            <thead>
                <tr>
                    <th scope="col">Obat</th>
                    <th scope="col">Total item</th>
                </tr>
            </thead>
            <tbody>
                @foreach($sale->details as $detail)
                    <tr>
                        <td>
                            <strong>{{ $detail->medicine?->name ?? 'Obat #'.$detail->medicine_id }}</strong>
                            <span class="item-info">{{ $detail->quantity }} × {{ $rupiah($detail->unit_price) }}</span>
                            @if($detail->discount > 0)
                                <span class="item-info">Diskon item {{ $rupiah($detail->discount) }}</span>
                            @endif
                        </td>
                        <td class="amount">{{ $rupiah($detail->line_total) }}</td>
                    </tr>
                @endforeach
                @if($sale->details->isEmpty())
                    <tr><td colspan="2">Belum ada rincian obat.</td></tr>
                @endif
            </tbody>
        </table>

        <dl class="totals">
            <div class="pair"><dt>Subtotal</dt><dd class="amount">{{ $rupiah($sale->subtotal) }}</dd></div>
            <div class="pair"><dt>Diskon transaksi</dt><dd class="amount">{{ $rupiah($sale->discount) }}</dd></div>
            <div class="pair total"><dt>Total</dt><dd class="amount">{{ $rupiah($sale->total) }}</dd></div>
            <div class="pair"><dt>Uang diterima</dt><dd class="amount">{{ $sale->hasReceiptCash() ? $rupiah($sale->paid_amount) : '—' }}</dd></div>
            <div class="pair"><dt>Kembalian</dt><dd class="amount">{{ $sale->hasReceiptCash() ? $rupiah($sale->change_amount) : '—' }}</dd></div>
            @unless($sale->hasReceiptCash())
                <small>Nominal tunai tidak tercatat.</small>
            @endunless
        </dl>
        <p class="thanks">Terima kasih.</p>
    </main>

    <script>
        document.getElementById('print-receipt').addEventListener('click', () => window.print());
    </script>
</body>
</html>
