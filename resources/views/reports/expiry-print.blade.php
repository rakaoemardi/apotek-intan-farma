<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Laporan Kedaluwarsa - Apotek Intan Farma</title>
    <style>
        * { box-sizing: border-box; }
        body { font: 12px/1.4 Arial,sans-serif; color: #000; margin: 16px; }
        header { text-align: center; margin-bottom: 14px; }
        h1 { font-size: 20px; margin: 0; } h2 { font-size: 16px; margin: 4px 0 10px; }
        .report-summary { display: grid; grid-template-columns: repeat(4,1fr); gap: 8px; margin: 12px 0; }
        .report-summary .card { border: 1px solid #555; padding: 8px; }
        .report-summary h4 { font-size: 14px; margin: 4px 0; overflow-wrap: anywhere; }
        .report-table { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 10px; }
        .report-table td, .report-table th { border: 1px solid #777; padding: 5px; vertical-align: top; overflow-wrap: anywhere; }
        .report-table th:first-child { width: 4%; } .report-table th:nth-child(3) { width: 19%; }
        .report-table th:nth-child(4) { width: 13%; } .report-table th:nth-child(7) { width: 14%; }
        .text-end { text-align: right; } .text-center { text-align: center; }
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
        <a href="{{ route('reports.expiry', $queryParams) }}">Kembali</a>
        <button type="button" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>
    <header>
        <h1>APOTEK INTAN FARMA</h1>
        <h2>Laporan Kedaluwarsa Obat</h2>
        <p>{{ $statusLabels[$status] }} | Tanggal kedaluwarsa: {{ $startDate ?? 'Tanpa batas awal' }}
            – {{ $endDate ?? 'Tanpa batas akhir' }}</p>
    </header>
    @include('reports.partials.expiry-summary')
    @include('reports.partials.expiry-table')
    <p>Dicetak: {{ now()->format('d/m/Y H:i') }}</p>
</body>
</html>
