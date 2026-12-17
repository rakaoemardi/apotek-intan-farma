#!/usr/bin/env python3
from pathlib import Path
from datetime import datetime
import argparse
import shutil

parser = argparse.ArgumentParser()
parser.add_argument('--check', action='store_true')
args = parser.parse_args()

controller = Path('app/Http/Controllers/ReportController.php')
if not Path('artisan').is_file() or not controller.is_file():
    raise SystemExit('Jalankan dari folder utama Laravel.')

source = controller.read_text()
old = """    public function sales(Request $request)
    {
        $query = Sale::where('status', 'completed');

        if ($request->filled('start_date')) {
            $query->whereDate('sold_at', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('sold_at', '<=', $request->end_date);
        }

        $sales = $query->latest()->paginate(20);

        $totalPenjualan = (clone $query)->sum('total');

        return view('reports.sales', compact(
            'sales',
            'totalPenjualan'
        ));
    }"""
new = r"""    public function sales(Request $request)
    {
        abort_unless($request->user()?->role === 'admin'
            && $request->user()?->is_active, 403);

        $endRules = ['nullable', 'date_format:Y-m-d'];
        if ($request->filled('start_date')) {
            $endRules[] = 'after_or_equal:start_date';
        }

        $filters = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => $endRules,
        ], [
            'end_date.after_or_equal' => 'Tanggal akhir tidak boleh sebelum tanggal awal.',
        ]);

        // Default: bulan berjalan. Dua kolom kosong berarti semua tanggal.
        $hasDateFilter = array_key_exists('start_date', $filters)
            || array_key_exists('end_date', $filters);
        $startDate = $hasDateFilter ? ($filters['start_date'] ?? null)
            : now()->startOfMonth()->toDateString();
        $endDate = $hasDateFilter ? ($filters['end_date'] ?? null)
            : now()->toDateString();
        $queryParams = [
            'start_date' => $startDate ?? '',
            'end_date' => $endDate ?? '',
        ];
        $printing = $request->boolean('cetak');

        // All report queries read a consistent snapshot of the SQLite database.
        $data = \Illuminate\Support\Facades\DB::transaction(function () use (
            $startDate, $endDate, $queryParams, $printing
        ) {
            // Eloquent's SoftDeletes scope excludes deleted invoices.
            $query = Sale::query()->whereIn('status', ['selesai', 'completed']);
            if ($startDate) {
                $query->whereDate('sold_at', '>=', $startDate);
            }
            if ($endDate) {
                $query->whereDate('sold_at', '<=', $endDate);
            }

            $totalTransaksi = (clone $query)->count();
            $totalPenjualan = round((float) (clone $query)->sum('total'), 2);
            $details = \App\Models\SaleDetail::query()
                ->whereIn('sale_id', (clone $query)->select('sales.id'))
                ->selectRaw('COALESCE(SUM(quantity), 0) AS item_count')
                ->selectRaw('COALESCE(SUM(quantity * cost_price), 0) AS cost_total')
                ->first();
            $totalItem = (int) $details->item_count;
            $totalModal = round((float) $details->cost_total, 2);
            $labaKotor = round($totalPenjualan - $totalModal, 2);
            $missingDetails = (clone $query)->whereDoesntHave('details')->count();

            $rows = $query->with(['user', 'details:id,sale_id,quantity,cost_price'])
                ->orderByDesc('sold_at')->orderByDesc('id');

            if ($printing) {
                abort_if($totalTransaksi > 1000, 422,
                    'Maksimal 1.000 transaksi per laporan cetak. Persempit periode tanggal.');
                $sales = $rows->get();
            } else {
                $sales = $rows->paginate(20)->appends($queryParams);
            }

            return compact('sales', 'totalTransaksi', 'totalItem',
                'totalPenjualan', 'totalModal', 'labaKotor', 'missingDetails');
        });

        return view($printing ? 'reports.sales-print' : 'reports.sales',
            $data + compact('startDate', 'endDate', 'queryParams', 'printing'));
    }"""
if source.count(old) != 1:
    raise SystemExit('Method sales berbeda dari versi yang diperiksa. Tidak ada file diubah. Kirim ReportController.php terbaru.')

files = {
    controller: source.replace(old, new, 1),
    Path('resources/views/reports/sales.blade.php'): r"""@extends('layouts.app')

@section('title', 'Laporan Penjualan')

@section('content')
<div class="container-fluid">
    <h3 class="fw-bold mb-3">Laporan Penjualan</h3>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('reports.sales') }}" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label for="start_date" class="form-label">Tanggal awal</label>
                    <input type="date" id="start_date" name="start_date" class="form-control"
                           value="{{ $startDate }}">
                </div>
                <div class="col-md-3">
                    <label for="end_date" class="form-label">Tanggal akhir</label>
                    <input type="date" id="end_date" name="end_date" class="form-control"
                           value="{{ $endDate }}">
                </div>
                <div class="col-md-6 d-flex gap-2 flex-wrap">
                    <button type="submit" class="btn btn-success">Tampilkan</button>
                    <a href="{{ route('reports.sales', ['start_date' => '', 'end_date' => '']) }}"
                       class="btn btn-outline-secondary">Semua tanggal</a>
                    @if($totalTransaksi <= 1000)
                        <a href="{{ route('reports.sales', $queryParams + ['cetak' => 1]) }}"
                           class="btn btn-outline-primary"><i class="bi bi-printer"></i> Cetak Laporan</a>
                    @endif
                </div>
            </form>
            @if($totalTransaksi > 1000)
                <small class="text-muted d-block mt-2">Persempit tanggal untuk mencetak maksimal 1.000 transaksi.</small>
            @endif
        </div>
    </div>

    @include('reports.partials.sales-summary')

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <h5>Rincian Transaksi</h5>
            <p class="text-muted mb-2">Menampilkan {{ $sales->firstItem() ?? 0 }}–{{ $sales->lastItem() ?? 0 }} dari {{ $totalTransaksi }} transaksi.</p>
            <div class="table-responsive">
                @include('reports.partials.sales-table')
            </div>
            {{ $sales->links('pagination::bootstrap-5') }}
        </div>
    </div>
</div>
@endsection
""",
    Path('resources/views/reports/partials/sales-summary.blade.php'): r"""<div class="row g-3 mb-3 report-summary">
    <div class="col-md-3">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <small>Jumlah Transaksi</small>
            <h4>{{ number_format($totalTransaksi, 0, ',', '.') }}</h4>
            <small>Jumlah unit terjual: {{ number_format($totalItem, 0, ',', '.') }}</small>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <small>Total Penjualan</small>
            <h4 class="text-success">Rp {{ number_format($totalPenjualan, 2, ',', '.') }}</h4>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <small>Total Harga Modal</small>
            <h4>Rp {{ number_format($totalModal, 2, ',', '.') }}</h4>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <small>Laba Kotor</small>
            <h4 class="{{ $labaKotor < 0 ? 'text-danger' : 'text-primary' }}">
                Rp {{ number_format($labaKotor, 2, ',', '.') }}
            </h4>
        </div></div>
    </div>
</div>
<p class="small text-muted">Laba kotor adalah penjualan bersih dikurangi harga modal obat terjual, sebelum biaya operasional.</p>
@if($missingDetails > 0)
    <p class="alert alert-warning">{{ $missingDetails }} transaksi tidak memiliki detail obat. Harga modal dan laba kotor perlu diverifikasi.</p>
@endif
""",
    Path('resources/views/reports/partials/sales-table.blade.php'): r"""<table class="table table-bordered table-striped align-middle report-table">
    <thead>
        <tr>
            <th>No.</th>
            <th>Tanggal</th>
            <th>No. Nota</th>
            <th>Petugas</th>
            <th class="text-end">Jml. Unit</th>
            <th class="text-end">Penjualan</th>
            <th class="text-end">Modal</th>
            <th class="text-end">Laba Kotor</th>
        </tr>
    </thead>
    <tbody>
        @forelse($sales as $sale)
            @php
                $modal = round($sale->details->sum(fn ($line) => (float) $line->cost_price * $line->quantity), 2);
            @endphp
            <tr>
                <td>{{ ($printing ? 1 : $sales->firstItem()) + $loop->index }}</td>
                <td>{{ $sale->sold_at?->format('d/m/Y H:i') ?? '-' }}</td>
                <td class="text-break">
                    @if($printing)
                        {{ $sale->invoice_number }}
                    @else
                        <a href="{{ route('sales.show', $sale) }}">{{ $sale->invoice_number }}</a>
                    @endif
                </td>
                <td>{{ $sale->user?->name ?? ('Petugas #'.$sale->user_id) }}</td>
                <td class="text-end">{{ number_format($sale->details->sum('quantity'), 0, ',', '.') }}</td>
                <td class="text-end">{{ number_format($sale->total, 2, ',', '.') }}</td>
                <td class="text-end">{{ number_format($modal, 2, ',', '.') }}</td>
                <td class="text-end">{{ number_format($sale->total - $modal, 2, ',', '.') }}</td>
            </tr>
        @empty
            <tr><td colspan="8" class="text-center">Tidak ada transaksi pada periode ini.</td></tr>
        @endforelse
    </tbody>
</table>
""",
    Path('resources/views/reports/sales-print.blade.php'): r"""<!doctype html>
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
        <p>Periode: {{ $startDate ?? 'Awal data' }} sampai {{ $endDate ?? 'Akhir data' }}</p>
    </header>
    @include('reports.partials.sales-summary')
    @include('reports.partials.sales-table')
    <p>Dicetak: {{ now()->format('d/m/Y H:i') }}</p>
</body>
</html>
""",
    Path('tests/Feature/SalesReportTest.php'): r"""<?php

namespace Tests\Feature;

use App\Models\Medicine;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesReportTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('Gunakan SQLite :memory: untuk tes ini.');
        }
    }

    private function fixture(): User
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $medicine = Medicine::create(['medicine_code' => 'REPORT-1', 'name' => 'Obat laporan',
            'purchase_price' => 9999, 'selling_price' => 9999]);

        $create = function ($index, $date, $status) use ($admin, $medicine) {
            $sale = Sale::create([
                'invoice_number' => 'REPORT-'.$index, 'user_id' => $admin->id,
                'sold_at' => $date, 'status' => $status,
                'subtotal' => 2500, 'discount' => 200, 'total' => 2300,
            ]);
            $sale->details()->create([
                'medicine_id' => $medicine->id, 'quantity' => 2,
                'unit_price' => 1250, 'cost_price' => 500, 'discount' => 0, 'line_total' => 2500,
            ]);
            return $sale;
        };

        for ($i = 0; $i < 22; $i++) {
            $create($i, '2026-12-14 10:00:00', $i === 0 ? 'completed' : 'selesai');
        }
        $create('pending', '2026-12-14 10:00:00', 'pending');
        $create('outside', '2026-12-15 10:00:00', 'selesai');

        // On versions with SoftDeletes, make sure archived transactions never count.
        if (method_exists(Sale::class, 'trashed')) {
            $create('deleted', '2026-12-14 10:00:00', 'selesai')->delete();
        }
        return $admin;
    }

    public function test_report_totals_use_all_filtered_invoices_not_only_current_page(): void
    {
        $this->actingAs($this->fixture());
        $filters = ['start_date' => '2026-12-14', 'end_date' => '2026-12-14'];
        $this->get(route('reports.sales', $filters))->assertOk()
            ->assertViewHas('totalTransaksi', 22)->assertViewHas('totalItem', 44)
            ->assertViewHas('totalPenjualan', 50600.0)
            ->assertViewHas('totalModal', 22000.0)->assertViewHas('labaKotor', 28600.0)
            ->assertViewHas('sales', fn ($p) => $p->perPage() === 20 && $p->count() === 20
                && str_contains($p->url(2), 'start_date=2026-12-14'));
        $this->get(route('reports.sales', $filters + ['page' => 2]))->assertOk()
            ->assertViewHas('sales', fn ($p) => $p->count() === 2)
            ->assertViewHas('totalPenjualan', 50600.0);
    }

    public function test_print_has_every_invoice_in_selected_period(): void
    {
        $this->actingAs($this->fixture())->get(route('reports.sales', [
            'start_date' => '2026-12-14', 'end_date' => '2026-12-14', 'cetak' => 1,
        ]))->assertOk()->assertViewIs('reports.sales-print')
            ->assertViewHas('sales', fn ($rows) => $rows->count() === 22)
            ->assertSee('APOTEK INTAN FARMA')->assertDontSee('REPORT-pending')
            ->assertDontSee('REPORT-outside')->assertDontSee('REPORT-deleted');
    }

    public function test_invalid_date_range_and_cashier_are_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)->from(route('reports.sales'))
            ->get(route('reports.sales', ['start_date' => '2026-12-15', 'end_date' => '2026-12-14']))
            ->assertSessionHasErrors('end_date');
        $this->actingAs(User::factory()->create(['role' => 'kasir', 'is_active' => true]))
            ->get(route('reports.sales'))->assertForbidden();
    }
}
"""
}

for path in files:
    if path != controller and path.exists():
        raise SystemExit(f'File sudah ada: {path}. Tidak ditimpa; kirim kode terbaru.')

if args.check:
    print('Kompatibilitas berhasil. Belum ada perubahan.')
    for path in files:
        print(' -', path)
    raise SystemExit(0)

backup = Path.home() / 'apotek-backups' / ('laporan-penjualan-' + datetime.now().strftime('%Y%m%d-%H%M%S-%f'))
dest = backup / controller
dest.parent.mkdir(parents=True, exist_ok=True)
shutil.copy2(controller, dest)
for path, content in files.items():
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(content)
print('Laporan penjualan dan pengujian berhasil ditambahkan.')
print('Cadangan controller:', backup)
