<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\StockMovement;

class StockMovementController extends Controller
{
    public function index(Request $request)
    {
        $rules = [
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d',
            'type' => 'nullable|in:in,out',
        ];

        if ($request->filled('start_date')) {
            $rules['end_date'] .= '|after_or_equal:start_date';
        }

        $request->validate($rules);

        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');
        $type = $request->input('type');

        $movements = StockMovement::with([
            'medicine',
            'medicineBatch',
            'user',
        ])
        ->when($startDate, function ($query) use ($startDate) {
            $query->whereDate('moved_at', '>=', $startDate);
        })
        ->when($endDate, function ($query) use ($endDate) {
            $query->whereDate('moved_at', '<=', $endDate);
        })
        ->when($type, function ($query) use ($type) {
            $query->where('movement_type', $type);
        })
        ->orderByDesc('moved_at')
        ->orderByDesc('id')
        ->paginate(20)
        ->withQueryString();

        return view('stock-movements.index', compact(
            'movements',
            'startDate',
            'endDate',
            'type'
        ));
    }
}
