<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Laporan Penjualan - Apotek Intan Farma</title>
    <style>
        * { box-sizing: border-box; }
        body { font: 12px/1.4 Arial,sans-serif; color: #000; margin: 16px; }
        h1 { font-size: 20px; margin: 0; } h2 { font-size: 16px; margin: 4px 0 12px; }
        header { text-align: center; margin-bottom: 16px; }
        .report-summary { display: grid; grid-template-columns: repeat(4,1fr); gap: 8px; margin: 12px 0; }
        .report-summary .card { border: 1px solid #444; padding: 8px; }
        .report-summary h4 { font-size: 14px; margin: 4px 0; overflow-wrap: anywhere; }
        .report-table { width: 100%; table-layout: fixed; border-collapse: collapse; font-size: 10px; }
        .report-table td, .report-table th { padding: 5px; border: 1px solid #777; vertical-align: top; overflow-wrap: anywhere; }
        .report-table th:first-child { width: 4%; }
        .report-table th:nth-child(3) { width: 23%; }
        .report-table th:nth-child(5) { width: 7%; }
        .text-end { text-align: right; }
        .text-center { text-align: center; }
        .actions { display: flex; gap: 12px; margin-bottom: 14px; }
        @page { size: A4 landscape; margin: 10mm; }
        @media print {
            body { margin: 0; }
            .actions { display: none; }
            thead { display: table-header-group; }
            tr, .report-summary { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <div class="actions">
        <a href="{{ route('reports.sales', $queryParams) }}">Kembali</a>
        <button type="button" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>
    <header>
        <h1>APOTEK INTAN FARMA</h1>
        <h2>Laporan Penjualan</h2>
        <p>Periode: {{ $startDate ?? 'Awal data' }} sampai {{ $endDate ?? 'Akhir data' }} · Petugas: {{ $cashierLabel }}</p>
    </header>
    @include('reports.partials.sales-summary')
    @include('reports.partials.sales-table')
    <p>Dicetak: {{ now()->format('d/m/Y H:i') }}</p>
</body>
</html>
