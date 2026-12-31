<?php

namespace App\Http\Controllers;

use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Services\DatabaseBackup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request, DatabaseBackup $backup)
    {
        $days = (int) ($request->validate(['days' => 'nullable|in:7,14,30'])['days'] ?? 7);
        $isAdmin = $request->user()->role === 'admin';
        $today = now()->startOfDay();
        $start = $today->copy()->subDays($days - 1);

        $stats = DB::transaction(function () use ($request, $isAdmin, $today, $start, $days) {
            $allSales = Sale::query()->whereIn('status', ['selesai', 'completed'])
                ->when(!$isAdmin, fn ($query) => $query->where('user_id', $request->user()->id));
            $period = (clone $allSales)->whereBetween('sold_at', [
                $start->toDateTimeString(), $today->copy()->endOfDay()->toDateTimeString(),
            ]);
            $todaySales = (clone $allSales)->whereDate('sold_at', $today->toDateString());
            $byDay = (clone $period)->selectRaw('DATE(sold_at) AS day, SUM(total) AS revenue, COUNT(*) AS transactions')
                ->groupByRaw('DATE(sold_at)')->get()->keyBy('day');
            $daily = [];
            for ($i = 0; $i < $days; $i++) {
                $date = $start->copy()->addDays($i);
                $row = $byDay->get($date->toDateString());
                $daily[] = ['date' => $date->format('d/m'), 'full_date' => $date->format('d/m/Y'),
                    'revenue' => (float) ($row->revenue ?? 0), 'transactions' => (int) ($row->transactions ?? 0)];
            }

            $revenueToday = (float) (clone $todaySales)->sum('total');
            $revenuePeriod = (float) (clone $period)->sum('total');
            $profitToday = null;
            $lowStock = $nearExpiry = $expired = null;
            if ($isAdmin) {
                $cost = SaleDetail::query()->whereIn('sale_id', (clone $todaySales)->select('id'))
                    ->selectRaw('COALESCE(SUM(cost_price * quantity), 0) AS total')->value('total');
                $profitToday = $revenueToday - (float) $cost;
                $lowStock = Medicine::where('is_active', true)
                    ->whereRaw('COALESCE((SELECT SUM(remaining_quantity) FROM medicine_batches WHERE medicine_id = medicines.id AND DATE(expiry_date) >= ? AND DATE(received_date) <= ?), 0) <= minimum_stock',
                        [$today->toDateString(), $today->toDateString()])->count();
                $nearExpiry = MedicineBatch::where('remaining_quantity', '>', 0)
                    ->whereDate('expiry_date', '>=', $today->toDateString())
                    ->whereDate('expiry_date', '<=', $today->copy()->addDays(90)->toDateString())->count();
                $expired = MedicineBatch::where('remaining_quantity', '>', 0)
                    ->whereDate('expiry_date', '<', $today->toDateString())->count();
            }

            return [
                'totalObat' => Medicine::count(),
                'totalTransaksi' => (clone $allSales)->count(),
                'totalStok' => MedicineBatch::sum('remaining_quantity'),
                'revenueToday' => $revenueToday,
                'transactionToday' => (clone $todaySales)->count(),
                'revenuePeriod' => $revenuePeriod, 'transactionPeriod' => (clone $period)->count(),
                'profitToday' => $profitToday, 'daily' => $daily,
                'lowStock' => $lowStock, 'nearExpiry' => $nearExpiry, 'expired' => $expired,
            ];
        });
        $lastBackup = $isAdmin ? $backup->latestTimestamp() : null;

        return view('dashboard', $stats + compact('days', 'isAdmin', 'lastBackup'));
    }
}
