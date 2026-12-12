<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\Medicine;

class SaleController extends Controller
{
    public function index()
    {
        $sales = Sale::with(['customer', 'user'])
            ->latest()
            ->paginate(10);

        return view('sales.index', compact('sales'));
    }

    public function create()
    {
        $medicines = Medicine::where('is_active', true)->get();

        return view('sales.create', compact('medicines'));
    }

    public function show(Sale $sale)
    {
        $sale->load(['customer', 'user', 'details.medicine', 'payments']);

        return view('sales.show', compact('sale'));
    }
}