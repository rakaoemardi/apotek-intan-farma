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
old = """    public function expiry()
    {
        $batches = MedicineBatch::with('medicine')
            ->where('remaining_quantity', '>', 0)
            ->whereDate('expiry_date', '<=', now()->addDays(90))
            ->orderBy('expiry_date')
            ->paginate(20);

        return view('reports.expiry', compact('batches'));
    }"""
new = r"""    public function expiry(Request $request)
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
            'status' => ['nullable', 'in:attention,expired,near,safe,all'],
        ], [
            'end_date.after_or_equal' => 'Tanggal akhir tidak boleh sebelum tanggal awal.',
        ]);

        $status = $filters['status'] ?? 'attention';
        $startDate = $filters['start_date'] ?? null;
        $endDate = $filters['end_date'] ?? null;
        $date = now();
        $today = $date->toDateString();
        $limit = $date->copy()->addDays(90)->toDateString();
        $statusLabels = [
            'attention' => 'Kedaluwarsa + segera kedaluwarsa',
            'expired' => 'Sudah kedaluwarsa',
            'near' => 'Segera kedaluwarsa (0–90 hari)',
            'safe' => 'Masih aman (>90 hari)',
            'all' => 'Semua stok tersisa',
        ];
        $queryParams = [
            'status' => $status,
            'start_date' => $startDate ?? '',
            'end_date' => $endDate ?? '',
        ];
        $printing = $request->boolean('cetak');

        $data = \Illuminate\Support\Facades\DB::transaction(function () use (
            $status, $startDate, $endDate, $today, $limit, $queryParams, $printing
        ) {
            $query = MedicineBatch::query()->where('remaining_quantity', '>', 0);

            switch ($status) {
                case 'expired':
                    $query->whereDate('expiry_date', '<', $today);
                    break;
                case 'near':
                    $query->whereDate('expiry_date', '>=', $today)
                        ->whereDate('expiry_date', '<=', $limit);
                    break;
                case 'safe':
                    $query->whereDate('expiry_date', '>', $limit);
                    break;
                case 'attention':
                    $query->whereDate('expiry_date', '<=', $limit);
                    break;
            }

            if ($startDate) {
                $query->whereDate('expiry_date', '>=', $startDate);
            }
            if ($endDate) {
                $query->whereDate('expiry_date', '<=', $endDate);
            }

            $totalBatch = (clone $query)->count();
            $totalStok = (int) (clone $query)->sum('remaining_quantity');
            $totalModal = round((float) (clone $query)
                ->selectRaw('COALESCE(SUM(remaining_quantity * purchase_price), 0) AS modal')
                ->value('modal'), 2);
            $expiredCount = (clone $query)->whereDate('expiry_date', '<', $today)->count();
            $nearCount = (clone $query)->whereDate('expiry_date', '>=', $today)
                ->whereDate('expiry_date', '<=', $limit)->count();

            $rows = $query->with('medicine')->orderBy('expiry_date')->orderBy('id');
            if ($printing) {
                abort_if($totalBatch > 1000, 422,
                    'Maksimal 1.000 batch per laporan cetak. Persempit filter.');
                $batches = $rows->get();
            } else {
                $batches = $rows->paginate(20)->appends($queryParams);
            }

            return compact('batches', 'totalBatch', 'totalStok', 'totalModal',
                'expiredCount', 'nearCount');
        });

        return view($printing ? 'reports.expiry-print' : 'reports.expiry',
            $data + compact('status', 'statusLabels', 'startDate', 'endDate',
                'today', 'limit', 'queryParams', 'printing'));
    }"""

if source.count(old) != 1:
    raise SystemExit('Method expiry berbeda. Tidak ada file diubah. Kirim ReportController.php terbaru.')

files = {
    controller: source.replace(old, new, 1),
    Path('resources/views/reports/expiry.blade.php'): r"""@extends('layouts.app')

@section('title', 'Laporan Kedaluwarsa')

@section('content')
<div class="container-fluid">
    <h3 class="fw-bold mb-3">Laporan Kedaluwarsa Obat</h3>
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('reports.expiry') }}" class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label for="status" class="form-label">Status kedaluwarsa</label>
                    <select id="status" name="status" class="form-select">
                        @foreach($statusLabels as $key => $label)
                            <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label for="start_date" class="form-label">Kedaluwarsa mulai</label>
                    <input type="date" name="start_date" id="start_date"
                           class="form-control" value="{{ $startDate }}">
                </div>
                <div class="col-md-4">
                    <label for="end_date" class="form-label">Kedaluwarsa sampai</label>
                    <input type="date" name="end_date" id="end_date"
                           class="form-control" value="{{ $endDate }}">
                </div>
                <div class="col-12 d-flex flex-wrap gap-2">
                    <button class="btn btn-success" type="submit">Tampilkan</button>
                    <a class="btn btn-outline-secondary" href="{{ route('reports.expiry') }}">Reset</a>
                    @if($totalBatch <= 1000)
                        <a class="btn btn-outline-primary"
                           href="{{ route('reports.expiry', $queryParams + ['cetak' => 1]) }}">
                            <i class="bi bi-printer"></i> Cetak Laporan
                        </a>
                    @endif
                </div>
            </form>
            @if($totalBatch > 1000)
                <p class="small text-muted mt-2 mb-0">Persempit filter agar dapat mencetak maksimal 1.000 batch.</p>
            @endif
        </div>
    </div>

    @include('reports.partials.expiry-summary')

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <h5>Rincian Batch</h5>
            <p class="text-muted">Menampilkan {{ $batches->firstItem() ?? 0 }}–{{ $batches->lastItem() ?? 0 }}
                dari {{ $totalBatch }} batch.</p>
            <div class="table-responsive">
                @include('reports.partials.expiry-table')
            </div>
            {{ $batches->links('pagination::bootstrap-5') }}
        </div>
    </div>
</div>
@endsection
""",
    Path('resources/views/reports/partials/expiry-summary.blade.php'): r"""<div class="row g-3 mb-3 report-summary">
    <div class="col-md-3">
        <div class="card h-100 border-0 shadow-sm"><div class="card-body">
            <small>Sudah Kedaluwarsa</small>
            <h4 class="text-danger">{{ number_format($expiredCount, 0, ',', '.') }} batch</h4>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card h-100 border-0 shadow-sm"><div class="card-body">
            <small>Segera Kedaluwarsa (90 Hari)</small>
            <h4 class="text-warning">{{ number_format($nearCount, 0, ',', '.') }} batch</h4>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card h-100 border-0 shadow-sm"><div class="card-body">
            <small>Total Stok Tersisa</small>
            <h4>{{ number_format($totalStok, 0, ',', '.') }}</h4>
            <small>{{ number_format($totalBatch, 0, ',', '.') }} batch</small>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card h-100 border-0 shadow-sm"><div class="card-body">
            <small>Nilai Modal Stok Tersisa</small>
            <h4>Rp {{ number_format($totalModal, 2, ',', '.') }}</h4>
        </div></div>
    </div>
</div>
<p class="small text-muted">Ringkasan sesuai filter aktif, berdasarkan stok tersisa dan harga beli masing-masing batch. Status dihitung per {{ $today }}.</p>
""",
    Path('resources/views/reports/partials/expiry-table.blade.php'): r"""<table class="table table-bordered table-striped align-middle report-table">
    <thead>
        <tr>
            <th>No.</th>
            <th>Kode Obat</th>
            <th>Nama Obat</th>
            <th>Batch</th>
            <th>Tanggal Masuk</th>
            <th>Kedaluwarsa</th>
            <th class="text-end">Stok Tersisa</th>
            <th class="text-end">Nilai Modal (Rp)</th>
            <th>Status</th>
        </tr>
    </thead>
    <tbody>
        @forelse($batches as $batch)
            @php
                $expiryDate = $batch->expiry_date?->toDateString();
            @endphp
            <tr>
                <td>{{ ($printing ? 1 : $batches->firstItem()) + $loop->index }}</td>
                <td>{{ $batch->medicine?->medicine_code ?? '-' }}</td>
                <td>{{ $batch->medicine?->name ?? ('Obat #'.$batch->medicine_id) }}</td>
                <td>{{ $batch->batch_number }}</td>
                <td>{{ $batch->received_date?->format('d/m/Y') ?? '-' }}</td>
                <td>{{ $batch->expiry_date?->format('d/m/Y') ?? '-' }}</td>
                <td class="text-end">{{ number_format($batch->remaining_quantity, 0, ',', '.') }}
                    {{ $batch->medicine?->unit }}</td>
                <td class="text-end">{{ number_format($batch->remaining_quantity * (float) $batch->purchase_price, 2, ',', '.') }}</td>
                <td>
                    @if(!$expiryDate)
                        <span class="badge bg-secondary">Tidak diketahui</span>
                    @elseif($expiryDate < $today)
                        <span class="badge bg-danger">Kedaluwarsa</span>
                    @elseif($expiryDate <= $limit)
                        <span class="badge bg-warning text-dark">Segera kedaluwarsa</span>
                    @else
                        <span class="badge bg-success">Aman</span>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="9" class="text-center">Tidak ada stok yang sesuai dengan filter.</td></tr>
        @endforelse
    </tbody>
</table>
""",
    Path('resources/views/reports/expiry-print.blade.php'): r"""<!doctype html>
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
        .report-table th:nth-child(4) { width: 7%; } .report-table th:nth-child(8) { width: 14%; }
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
""",
    Path('tests/Feature/ExpiryReportTest.php'): r"""<?php

namespace Tests\Feature;

use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpiryReportTest extends TestCase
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
        $this->travelTo(now()->setDate(2026, 12, 17)->startOfDay());
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $medicine = Medicine::create([
            'medicine_code' => 'EXP-REPORT', 'name' => 'Obat laporan kedaluwarsa',
            'purchase_price' => 9999, 'selling_price' => 9999,
        ]);
        $create = fn ($number, $days, $stock = 2) => MedicineBatch::create([
            'medicine_id' => $medicine->id, 'batch_number' => (string) $number,
            'received_date' => now()->subDays(100)->toDateString(),
            'expiry_date' => now()->addDays($days)->toDateString(),
            'initial_quantity' => 2, 'remaining_quantity' => $stock,
            'purchase_price' => 1000, 'selling_price' => 1500,
        ]);
        for ($i = 1; $i <= 21; $i++) {
            $create($i, -1);
        }
        $create(22, 0);
        $create(23, 90);
        $create(24, 91);
        $create(25, -1, 0);
        return $admin;
    }

    public function test_default_filters_and_totals_across_pages(): void
    {
        $this->actingAs($this->fixture());
        $this->get(route('reports.expiry'))->assertOk()
            ->assertViewHas('totalBatch', 23)->assertViewHas('totalStok', 46)
            ->assertViewHas('totalModal', 46000.0)
            ->assertViewHas('expiredCount', 21)->assertViewHas('nearCount', 2)
            ->assertViewHas('batches', fn ($p) => $p->perPage() === 20 && $p->count() === 20
                && str_contains($p->url(2), 'status=attention'));

        $this->get(route('reports.expiry', ['status' => 'attention', 'page' => 2]))
            ->assertOk()->assertViewHas('batches', fn ($p) => $p->count() === 3)
            ->assertViewHas('totalModal', 46000.0);
    }

    public function test_status_and_expiry_date_filters(): void
    {
        $this->actingAs($this->fixture());
        foreach (['expired' => 21, 'near' => 2, 'safe' => 1, 'all' => 24] as $status => $count) {
            $this->get(route('reports.expiry', ['status' => $status]))
                ->assertOk()->assertViewHas('totalBatch', $count);
        }
        $this->get(route('reports.expiry', [
            'status' => 'all', 'start_date' => '2026-12-17', 'end_date' => '2026-12-17',
        ]))->assertOk()->assertViewHas('totalBatch', 1)
            ->assertViewHas('nearCount', 1);
    }

    public function test_print_contains_all_filtered_batches_and_does_not_change_stock(): void
    {
        $this->actingAs($this->fixture())->get(route('reports.expiry', [
            'status' => 'attention', 'cetak' => 1,
        ]))->assertOk()->assertViewIs('reports.expiry-print')
            ->assertViewHas('batches', fn ($rows) => $rows->count() === 23)
            ->assertSee('APOTEK INTAN FARMA');
        $this->assertDatabaseCount('medicine_batches', 25);
        $this->assertSame(48, (int) MedicineBatch::sum('remaining_quantity'));
    }

    public function test_invalid_date_and_cashier_access_are_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)->from(route('reports.expiry'))
            ->get(route('reports.expiry', ['start_date' => '2026-12-17', 'end_date' => '2026-12-16']))
            ->assertSessionHasErrors('end_date');
        $this->actingAs(User::factory()->create(['role' => 'kasir', 'is_active' => true]))
            ->get(route('reports.expiry'))->assertForbidden();
    }
}
"""
}

for path in files:
    if path != controller and path.exists():
        raise SystemExit(f'File sudah ada: {path}. Tidak ditimpa.')

if args.check:
    print('Kompatibilitas berhasil. Belum ada perubahan.')
    for path in files:
        print(' -', path)
    raise SystemExit(0)

backup = Path.home() / 'apotek-backups' / ('laporan-kedaluwarsa-' + datetime.now().strftime('%Y%m%d-%H%M%S-%f'))
dest = backup / controller
dest.parent.mkdir(parents=True, exist_ok=True)
shutil.copy2(controller, dest)
for path, content in files.items():
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(content)
print('Laporan kedaluwarsa dan pengujian berhasil ditambahkan.')
print('Cadangan controller:', backup)
