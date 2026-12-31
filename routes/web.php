<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\MedicineController;
use App\Http\Controllers\MedicineBatchController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\SaleAdminController;
use App\Http\Controllers\StockMovementController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\StockOpnameController;
use App\Http\Controllers\ActivityLogController;

/*
|--------------------------------------------------------------------------
| ROUTE TAMU
|--------------------------------------------------------------------------
*/

Route::middleware('guest')->group(function () {
    Route::get('/', [AuthController::class, 'login'])->name('login');
    Route::get('/login', [AuthController::class, 'login']);
    Route::post('/login', [AuthController::class, 'authenticate'])
        ->name('login.authenticate');
});

/*
|--------------------------------------------------------------------------
| ROUTE PENGGUNA LOGIN
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function () {

    Route::post('/logout', [AuthController::class, 'logout'])
        ->name('logout');

    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->name('dashboard');

    /*
    |--------------------------------------------------------------------------
    | ROUTE ADMIN
    |--------------------------------------------------------------------------
    */

    Route::middleware('role:admin')->group(function () {

        Route::get('/stock-opnames', [StockOpnameController::class, 'index'])->name('opnames.index');
        Route::post('/stock-opnames/{batch}', [StockOpnameController::class, 'store'])->name('opnames.store');
        Route::get('/activity-logs', [ActivityLogController::class, 'index'])->name('audit.index');


        // Koreksi penjualan hanya untuk admin.
        Route::get('/sales/{sale}/edit', [SaleAdminController::class, 'edit'])
            ->name('sales.edit');
        Route::put('/sales/{sale}', [SaleAdminController::class, 'update'])
            ->name('sales.update');
        Route::delete('/sales/{sale}', [SaleAdminController::class, 'destroy'])
            ->name('sales.destroy');

        // Koreksi per baris detail penjualan (khusus admin).
        Route::put('/sales/{sale}/items/{detail}', [SaleAdminController::class, 'updateItem'])
            ->whereNumber('detail')->name('sales.items.update');
        Route::delete('/sales/{sale}/items/{detail}', [SaleAdminController::class, 'destroyItem'])
            ->whereNumber('detail')->name('sales.items.destroy');


        // Kategori
        Route::resource('categories', CategoryController::class)
            ->except(['show']);

        // Data obat
        Route::resource('medicines', MedicineController::class)
            ->except(['show']);

        // Batch dan tanggal kedaluwarsa
        Route::get('/batches', [MedicineBatchController::class, 'index'])
        ->name('batches.index');

    Route::get('/batches/create', [MedicineBatchController::class, 'create'])
        ->name('batches.create');

    Route::post('/batches', [MedicineBatchController::class, 'store'])
        ->name('batches.store');

    Route::get('/batches/issue', [MedicineBatchController::class, 'issueForm'])
        ->name('batches.issueForm');

    Route::post('/batches/issue', [MedicineBatchController::class, 'issue'])
        ->name('batches.issue');
        
        // Riwayat stok
        Route::get('/stock-movements', [StockMovementController::class, 'index'])
            ->name('stock-movements.index');



        // Laporan
        Route::get('/reports/sales', [ReportController::class, 'sales'])
            ->name('reports.sales');

        Route::get('/reports/expiry', [ReportController::class, 'expiry'])
            ->name('reports.expiry');

        // Pengguna
        Route::resource('users', UserController::class)
            ->only(['index', 'store', 'update', 'destroy']);
    });

    /*
    |--------------------------------------------------------------------------
    | ROUTE ADMIN DAN KASIR
    |--------------------------------------------------------------------------
    */

    Route::middleware('role:admin,kasir')->group(function () {

        Route::post('/sales', [SaleController::class, 'store'])
            ->name('sales.store');
        // Transaksi
        
        Route::get('/sales', [SaleController::class, 'index'])
            ->name('sales.index');

        Route::get('/sales/create', [SaleController::class, 'create'])
            ->name('sales.create');

        Route::get('/sales/{sale}/nota/{paper?}', [SaleController::class, 'receipt'])
            ->whereIn('paper', ['58', '80'])
            ->name('sales.receipt');

        Route::get('/sales/{sale}', [SaleController::class, 'show'])
            ->name('sales.show');
    });
});