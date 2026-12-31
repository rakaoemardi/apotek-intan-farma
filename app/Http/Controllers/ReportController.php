<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\SaleDetail;
use App\Models\MedicineBatch;
use App\Models\User;
use App\Support\SalesReportExcel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ReportController extends Controller
{
    public function sales(Request $request)
    {
        abort_unless($request->user()?->role === 'admin'
            && $request->user()?->is_active, 403);

        $periodLabels = [
            'daily' => 'Harian', 'weekly' => 'Mingguan', 'monthly' => 'Bulanan',
            'yearly' => 'Tahunan', 'custom' => 'Rentang khusus', 'all' => 'Semua tanggal',
        ];
        $filters = $request->validate([
            'period' => ['nullable', 'in:daily,weekly,monthly,yearly,custom,all'],
            'user_id' => ['nullable', 'integer', 'min:1'],
            'export' => ['nullable', 'in:xlsx'],
        ]);

        $userId = isset($filters['user_id']) ? (int) $filters['user_id'] : null;
        $period = $filters['period'] ?? null;
        // Legacy links with date bounds keep their meaning. Without a preset
        // or dates, start on the current calendar month.
        $legacyDates = $period === null && ($request->has('start_date') || $request->has('end_date'));
        $period ??= $legacyDates ? 'custom' : 'monthly';
        $startDate = $endDate = null;
        $periodDate = now()->toDateString();

        if ($period === 'custom') {
            $endRules = ['nullable', 'date_format:Y-m-d'];
            if ($request->filled('start_date')) {
                $endRules[] = 'after_or_equal:start_date';
            }
            $dates = $request->validate([
                'start_date' => ['nullable', 'date_format:Y-m-d'],
                'end_date' => $endRules,
            ], [
                'end_date.after_or_equal' => 'Tanggal akhir tidak boleh sebelum tanggal awal.',
            ]);
            $startDate = $dates['start_date'] ?? null;
            $endDate = $dates['end_date'] ?? null;
            $periodDate = $startDate ?? $endDate ?? $periodDate;
            if ($legacyDates && !$startDate && !$endDate) {
                $period = 'all';
            }
        } elseif ($period !== 'all') {
            $date = $request->validate(['period_date' => ['nullable', 'date_format:Y-m-d']]);
            $reference = CarbonImmutable::parse($date['period_date'] ?? $periodDate)->startOfDay();
            $periodDate = $reference->toDateString();
            [$first, $last] = match ($period) {
                'daily' => [$reference, $reference],
                'weekly' => [
                    $reference->startOfWeek(CarbonImmutable::MONDAY),
                    $reference->endOfWeek(CarbonImmutable::SUNDAY),
                ],
                'monthly' => [$reference->startOfMonth(), $reference->endOfMonth()],
                'yearly' => [$reference->startOfYear(), $reference->endOfYear()],
            };
            $startDate = $first->toDateString();
            $endDate = $last->toDateString();
        }

        // Keep the exact selected reference date in print/back links so
        // a midnight rollover cannot silently change a report's scope.
        $queryParams = [
            'period' => $period,
            'period_date' => $periodDate,
            'start_date' => $startDate ?? '',
            'end_date' => $endDate ?? '',
            'user_id' => $userId ?? '',
        ];
        $printing = $request->boolean('cetak');
        $exporting = ($filters['export'] ?? null) === 'xlsx';
        abort_if($printing && $exporting, 422, 'Pilih cetak laporan atau export Excel.');

        $excelPath = null;
        try {
            // All report queries read a consistent snapshot of the SQLite database.
            $data = \Illuminate\Support\Facades\DB::transaction(function () use (
                $startDate, $endDate, $printing, $userId, $exporting, $period, $periodLabels, &$excelPath
            ) {
                // Include current cashiers/admins plus historical sales operators,
                // even if the account was deactivated, deleted, or its role changed.
                $cashiers = User::withTrashed()
                    ->where(function (Builder $users) {
                        $users->whereIn('role', ['kasir', 'admin'])
                            ->orWhereHas('sales', fn (Builder $sales) =>
                                $sales->whereIn('status', ['selesai', 'completed']));
                    })
                    ->orderBy('name')->orderBy('id')
                    ->get(['id', 'name', 'role', 'is_active', 'deleted_at'])
                    ->map(fn (User $user) => [
                        'id' => (int) $user->id,
                        'name' => $user->name,
                        'label' => $user->name.' — '.match ($user->role) {
                            'kasir' => 'Kasir', 'admin' => 'Admin', default => 'Petugas lama',
                        }.($user->trashed() ? ' (dihapus)' : (!$user->is_active ? ' (nonaktif)' : '')),
                    ]);
                $selectedCashier = $userId === null ? null : $cashiers->firstWhere('id', $userId);
                if ($userId !== null && $selectedCashier === null) {
                    throw ValidationException::withMessages(['user_id' => 'Petugas penjualan tidak ditemukan.']);
                }
                $cashierLabel = $selectedCashier['label'] ?? 'Semua petugas';

                // Eloquent's SoftDeletes scope excludes deleted invoices.
                $query = Sale::query()->whereIn('status', ['selesai', 'completed']);
                if ($userId !== null) {
                    $query->where('sales.user_id', $userId);
                }
                if ($startDate) {
                    $query->whereDate('sold_at', '>=', $startDate);
                }
                if ($endDate) {
                    $query->whereDate('sold_at', '<=', $endDate);
                }

                $totalTransaksi = (clone $query)->count();
                if ($exporting) {
                    abort_if($totalTransaksi > SalesReportExcel::MAX_TRANSACTIONS, 422,
                        'Maksimal 50.000 transaksi per file Excel. Persempit periode atau pilih petugas.');
                }
                $totalPenjualan = round((float) (clone $query)->sum('total'), 2);
                $details = SaleDetail::query()
                    ->whereIn('sale_id', (clone $query)->select('sales.id'))
                    ->selectRaw('COALESCE(SUM(quantity), 0) AS item_count')
                    ->selectRaw('COALESCE(SUM(quantity * cost_price), 0) AS cost_total')
                    ->first();
                $totalItem = (int) $details->item_count;
                $totalModal = round((float) $details->cost_total, 2);
                $labaKotor = round($totalPenjualan - $totalModal, 2);
                $missingDetails = (clone $query)->whereDoesntHave('details')->count();

                // Analytics uses every matching invoice. Do not fetch transaction rows
                // on screen; retain the original, complete transaction table for print.
                $chart = null;
                $topMedicines = [];
                $sales = null;
                if ($printing) {
                    abort_if($totalTransaksi > 1000, 422,
                        'Maksimal 1.000 transaksi per laporan cetak. Persempit periode tanggal.');
                    $sales = (clone $query)->with(['user', 'details:id,sale_id,quantity,cost_price'])
                        ->orderByDesc('sold_at')->orderByDesc('id')->get();
                } else {
                    $chart = $this->salesChart($query, $startDate, $endDate, $totalTransaksi);
                    $topMedicines = $this->topMedicines($query);
                }

                if ($exporting) {
                    // Generate the entire workbook while the read snapshot is still
                    // open; all sheets use the same filtered, non-deleted invoices.
                    $summary = compact('startDate', 'endDate', 'cashierLabel', 'totalTransaksi', 'totalItem',
                        'totalPenjualan', 'totalModal', 'labaKotor', 'missingDetails')
                        + ['periodLabel' => $periodLabels[$period]];
                    $excelPath = (new SalesReportExcel())->create(
                        $summary, $this->salesExportRows($query), $chart, $topMedicines
                    );
                }

                return compact('sales', 'totalTransaksi', 'totalItem',
                    'totalPenjualan', 'totalModal', 'labaKotor', 'missingDetails', 'chart', 'topMedicines',
                    'cashiers', 'cashierLabel');
            });

            if ($exporting) {
                $filename = 'laporan-penjualan-'.($startDate ?? 'awal').'-'.($endDate ?? 'akhir')
                    .($userId === null ? '' : '-petugas-'.$userId).'.xlsx';
                return response()->download($excelPath, $filename, [
                    'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'Cache-Control' => 'private, no-store',
                    'X-Content-Type-Options' => 'nosniff',
                ])->deleteFileAfterSend(true);
            }
        } catch (\Throwable $exception) {
            // Also remove the workbook if the read transaction or construction
            // of the download response fails after a successful file write.
            if ($excelPath !== null && is_file($excelPath)) {
                @unlink($excelPath);
            }
            throw $exception;
        }

        return view($printing ? 'reports.sales-print' : 'reports.sales',
            $data + compact('startDate', 'endDate', 'queryParams', 'printing',
                'period', 'periodDate', 'periodLabels', 'userId'));
    }

    private function salesExportRows(Builder $query): iterable
    {
        // A single aggregate row per invoice, not a join to individual items.
        // Query builder joins also retain historical names of soft-deleted users.
        $details = SaleDetail::query()
            ->whereIn('sale_id', (clone $query)->select('sales.id'))
            ->selectRaw('sale_id, SUM(quantity) AS unit_count, SUM(quantity * cost_price) AS cost_total')
            ->groupBy('sale_id');

        return (clone $query)->toBase()
            ->leftJoinSub($details->toBase(), 'export_details', 'export_details.sale_id', '=', 'sales.id')
            ->leftJoin('users', 'users.id', '=', 'sales.user_id')
            ->select('sales.invoice_number', 'sales.sold_at', 'sales.total', 'sales.user_id', 'users.name as cashier_name')
            ->selectRaw('COALESCE(export_details.unit_count, 0) AS unit_count, COALESCE(export_details.cost_total, 0) AS cost_total')
            ->orderByDesc('sales.sold_at')->orderByDesc('sales.id')
            ->cursor();
    }

    private function salesChart(Builder $query, ?string $start, ?string $end, int $count): array
    {
        if ($count === 0) {
            return ['period' => 'hari', 'points' => []];
        }

        $bounds = (clone $query)->toBase()
            ->selectRaw('MIN(DATE(sold_at)) AS first_sale, MAX(DATE(sold_at)) AS last_sale')->first();
        $first = CarbonImmutable::parse($start ?? $bounds->first_sale)->startOfDay();
        $last = CarbonImmutable::parse($end ?? $bounds->last_sale)->startOfDay();
        $days = (int) $first->diffInDays($last) + 1;
        $months = ($last->year - $first->year) * 12 + $last->month - $first->month + 1;
        $years = $last->year - $first->year + 1;

        // Bounded chronological buckets, including periods with zero sales.
        // A very long range uses multi-year buckets instead of thousands of bars.
        $points = [];
        $yearStep = max(1, (int) ceil($years / 40));
        if ($days <= 45) {
            $period = 'hari';
            $length = 10;
            for ($day = $first; $day->lte($last); $day = $day->addDay()) {
                $points[$day->toDateString()] = [
                    'label' => $day->format('d/m'), 'date' => $day->format('d/m/Y'),
                    'revenue' => 0.0, 'transactions' => 0, 'cost' => 0.0, 'profit' => 0.0,
                ];
            }
        } elseif ($months <= 36) {
            $period = 'bulan';
            $length = 7;
            for ($month = $first->startOfMonth(); $month->lte($last); $month = $month->addMonth()) {
                $points[$month->format('Y-m')] = [
                    'label' => $month->format('m/Y'), 'date' => $month->format('m/Y'),
                    'revenue' => 0.0, 'transactions' => 0, 'cost' => 0.0, 'profit' => 0.0,
                ];
            }
        } else {
            $period = $yearStep === 1 ? 'tahun' : 'kelompok tahun';
            $length = 4;
            for ($year = $first->year; $year <= $last->year; $year += $yearStep) {
                $finalYear = min($year + $yearStep - 1, $last->year);
                $label = $finalYear === $year ? (string) $year : $year.'–'.$finalYear;
                $points[$year] = [
                    'label' => $label, 'date' => $label,
                    'revenue' => 0.0, 'transactions' => 0, 'cost' => 0.0, 'profit' => 0.0,
                ];
            }
        }

        // DATE and SUBSTR match the report's date filtering in SQLite and MySQL.
        // The expression is internal; no user input is included in raw SQL.
        $bucket = "SUBSTR(DATE(sales.sold_at), 1, {$length})";
        // One aggregated cost row per invoice prevents its total being counted
        // repeatedly when an invoice contains multiple medicines/batches.
        $costs = SaleDetail::query()
            ->whereIn('sale_id', (clone $query)->select('sales.id'))
            ->selectRaw('sale_id, SUM(quantity * cost_price) AS cost')
            ->groupBy('sale_id');
        $totals = (clone $query)->toBase()
            ->leftJoinSub($costs->toBase(), 'detail_costs', 'detail_costs.sale_id', '=', 'sales.id')
            ->selectRaw("{$bucket} AS period_key, COUNT(*) AS transactions, COALESCE(SUM(sales.total), 0) AS revenue, COALESCE(SUM(detail_costs.cost), 0) AS cost")
            ->groupByRaw($bucket)->get();

        foreach ($totals as $row) {
            $key = $length === 4
                ? $first->year + intdiv((int) $row->period_key - $first->year, $yearStep) * $yearStep
                : $row->period_key;
            if (isset($points[$key])) {
                $points[$key]['revenue'] += (float) $row->revenue;
                $points[$key]['transactions'] += (int) $row->transactions;
                $points[$key]['cost'] += (float) $row->cost;
            }
        }
        foreach ($points as &$point) {
            $point['revenue'] = round($point['revenue'], 2);
            $point['cost'] = round($point['cost'], 2);
            $point['profit'] = round($point['revenue'] - $point['cost'], 2);
        }
        unset($point);

        return ['period' => $period, 'points' => array_values($points)];
    }

    private function topMedicines(Builder $query): array
    {
        // Count units from the same completed, non-deleted invoices; combine
        // separate batch allocations under one medicine ID, including inactive
        // medicines sold historically.
        return SaleDetail::query()
            ->whereIn('sale_details.sale_id', (clone $query)->select('sales.id'))
            ->leftJoin('medicines', 'medicines.id', '=', 'sale_details.medicine_id')
            ->selectRaw('sale_details.medicine_id, medicines.name, medicines.medicine_code, medicines.unit, SUM(sale_details.quantity) AS units_sold')
            ->groupBy('sale_details.medicine_id', 'medicines.name', 'medicines.medicine_code', 'medicines.unit')
            ->havingRaw('SUM(sale_details.quantity) > 0')
            ->orderByDesc('units_sold')->orderBy('medicines.name')->orderBy('sale_details.medicine_id')
            ->limit(10)->get()->map(fn ($row) => [
                'id' => (int) $row->medicine_id,
                'name' => $row->name ?? 'Obat #'.$row->medicine_id,
                'code' => $row->medicine_code,
                'unit' => $row->unit ?: 'unit',
                'quantity' => (int) $row->units_sold,
            ])->all();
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