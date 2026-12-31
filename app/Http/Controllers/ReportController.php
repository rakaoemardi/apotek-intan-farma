<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\MedicineBatch;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function sales(Request $request)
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
    }

    public function expiry(Request $request)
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
    }
}