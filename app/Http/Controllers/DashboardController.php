<?php

namespace App\Http\Controllers;

use App\Models\Medicine;
use App\Models\Sale;
use App\Models\MedicineBatch;

class DashboardController extends Controller
{
    public function index()
    {
        return view('dashboard', [
            'totalObat' => Medicine::count(),
            'totalTransaksi' => Sale::count(),
            'totalStok' => MedicineBatch::sum('remaining_quantity'),
        ]);
    }
}