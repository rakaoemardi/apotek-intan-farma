<?php

namespace App\Http\Controllers;

use App\Models\StockMovement;

class StockMovementController extends Controller
{
    public function index()
    {
        $movements = StockMovement::with([
            'medicine',
            'medicineBatch',
            'user'
        ])->latest()->paginate(15);

        return view('stock-movements.index', compact('movements'));
    }
}