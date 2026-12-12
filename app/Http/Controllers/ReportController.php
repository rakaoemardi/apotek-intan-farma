<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\MedicineBatch;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function sales(Request $request)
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
    }

    public function expiry()
    {
        $batches = MedicineBatch::with('medicine')
            ->where('remaining_quantity', '>', 0)
            ->whereDate('expiry_date', '<=', now()->addDays(90))
            ->orderBy('expiry_date')
            ->paginate(20);

        return view('reports.expiry', compact('batches'));
    }
}