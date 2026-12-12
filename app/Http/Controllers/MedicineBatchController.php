<?php

namespace App\Http\Controllers;

use App\Models\Medicine;
use App\Models\MedicineBatch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MedicineBatchController extends Controller
{
    // Daftar seluruh stok obat
    public function index()
    {
        $batches = MedicineBatch::with('medicine')
            ->orderBy('expiry_date')
            ->paginate(15);

        $totalStok = MedicineBatch::sum('remaining_quantity');

        $stokMenipis = Medicine::withSum(
            'batches',
            'remaining_quantity'
        )->get()->filter(function ($medicine) {
            return ($medicine->batches_sum_remaining_quantity ?? 0)
                <= $medicine->minimum_stock;
        });

        $hampirExpired = MedicineBatch::with('medicine')
            ->whereDate('expiry_date', '>=', now()->toDateString())
            ->whereDate('expiry_date', '<=', now()->addDays(90)->toDateString())
            ->where('remaining_quantity', '>', 0)
            ->orderBy('expiry_date')
            ->get();

        $sudahExpired = MedicineBatch::with('medicine')
            ->whereDate('expiry_date', '<', now()->toDateString())
            ->where('remaining_quantity', '>', 0)
            ->get();

        return view('batches.index', compact(
            'batches',
            'totalStok',
            'stokMenipis',
            'hampirExpired',
            'sudahExpired'
        ));
    }

    // Form stok masuk
    public function create()
    {
        $medicines = Medicine::where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('batches.create', compact('medicines'));
    }

    // Simpan stok masuk
    public function store(Request $request)
    {
        $request->validate([
            'medicine_id' => 'required|exists:medicines,id',
            'batch_number' => 'required|string|max:100',
            'received_date' => 'required|date',
            'expiry_date' => 'required|date|after:received_date',
            'initial_quantity' => 'required|integer|min:1',
            'purchase_price' => 'required|numeric|min:0',
            'selling_price' => 'required|numeric|min:0',
        ]);

        MedicineBatch::create([
            'medicine_id' => $request->medicine_id,
            'batch_number' => $request->batch_number,
            'received_date' => $request->received_date,
            'expiry_date' => $request->expiry_date,
            'initial_quantity' => $request->initial_quantity,
            'remaining_quantity' => $request->initial_quantity,
            'purchase_price' => $request->purchase_price,
            'selling_price' => $request->selling_price,
        ]);

        return redirect()
            ->route('batches.index')
            ->with('success', 'Stok obat berhasil ditambahkan.');
    }

    // Form pengeluaran stok
    public function issueForm()
    {
        $medicines = Medicine::where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('batches.issue', compact('medicines'));
    }

    // Pengeluaran stok otomatis berdasarkan FEFO
    public function issue(Request $request)
    {
        $request->validate([
            'medicine_id' => 'required|exists:medicines,id',
            'quantity' => 'required|integer|min:1',
        ]);

        DB::transaction(function () use ($request) {

            $batches = MedicineBatch::where(
                'medicine_id',
                $request->medicine_id
            )
                ->where('remaining_quantity', '>', 0)
                ->whereDate('expiry_date', '>=', now()->toDateString())
                ->orderBy('expiry_date')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $totalStok = $batches->sum('remaining_quantity');

            if ($totalStok < $request->quantity) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'quantity' => 'Stok tersedia tidak mencukupi. Stok saat ini: ' . $totalStok,
                ]);
            }

            $sisaPengeluaran = $request->quantity;

            foreach ($batches as $batch) {

                if ($sisaPengeluaran <= 0) {
                    break;
                }

                $jumlahDiambil = min(
                    $batch->remaining_quantity,
                    $sisaPengeluaran
                );

                $batch->decrement(
                    'remaining_quantity',
                    $jumlahDiambil
                );

                $sisaPengeluaran -= $jumlahDiambil;
            }
        });

        return redirect()
            ->route('batches.index')
            ->with('success', 'Pengeluaran stok berhasil menggunakan metode FEFO.');
    }
}