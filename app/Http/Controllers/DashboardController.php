<?php

namespace App\Http\Controllers;

use App\Models\Medicine;
use App\Models\Customer;
use App\Models\Sale;
use App\Models\MedicineBatch;

class DashboardController extends Controller
{
    public function index()
    {
        return view('dashboard', [
            'totalObat' => Medicine::count(),
            'totalPelanggan' => Customer::count(),
            'totalTransaksi' => Sale::count(),
            'totalStok' => MedicineBatch::sum('remaining_quantity'),
        ]);
    }
}