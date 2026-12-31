<?php

namespace App\Http\Controllers;

use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MedicineBatchController extends Controller
{
    // Daftar seluruh stok obat
    public function index()
    {
        $sort = request()->query('sort', 'expiry');

        if (!in_array($sort, [
            'expiry', 'received_desc', 'received_asc', 'name_asc', 'name_desc',
        ], true)) {
            $sort = 'expiry';
        }

        $query = MedicineBatch::with('medicine')
            ->select('medicine_batches.*')
            ->where('medicine_batches.remaining_quantity', '>', 0);

        switch ($sort) {
            case 'received_desc':
            case 'received_asc':
                $query->orderByRaw('CASE WHEN medicine_batches.received_date IS NULL THEN 1 ELSE 0 END')
                    ->orderBy('medicine_batches.received_date', $sort === 'received_desc' ? 'desc' : 'asc');
                break;

            case 'name_asc':
            case 'name_desc':
                $query->leftJoin('medicines', 'medicines.id', '=', 'medicine_batches.medicine_id')
                    ->orderByRaw('LOWER(medicines.name) ' . ($sort === 'name_asc' ? 'ASC' : 'DESC'));
                break;

            default:
                $query->orderBy('medicine_batches.expiry_date');
        }

        $batches = $query->orderBy('medicine_batches.id')
            ->paginate(15)
            ->appends(['sort' => $sort]);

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
            'sort',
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
        $data = $request->validate([
            'medicine_id' => 'required|exists:medicines,id,is_active,1',
            'received_date' => 'required|date|before_or_equal:today',
            'expiry_date' => 'required|date|after:received_date|after_or_equal:today',
            'initial_quantity' => 'required|integer|min:1',
            'purchase_price' => 'required|numeric|min:0',
            'selling_price' => 'required|numeric|min:0',
        ]);

        $batch = DB::transaction(function () use ($data) {

            // Ambil write lock SQLite sebelum menghitung nomor batch
            $locked = Medicine::whereKey($data['medicine_id'])
                ->where('is_active', true)
                ->toBase()
                ->update(['id' => DB::raw('id')]);

            if ($locked !== 1) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'medicine_id' => 'Obat tidak tersedia.',
                ]);
            }

            // Nomor batch terakhir berdasarkan ID obat
            $lastBatchNumber = MedicineBatch::where(
                'medicine_id',
                $data['medicine_id']
            )->max(DB::raw('CAST(batch_number AS INTEGER)'));

            // Nomor batch otomatis
            $batchNumber = (string) ((int) $lastBatchNumber + 1);

            $batch = MedicineBatch::create([
                'medicine_id' => $data['medicine_id'],
                'batch_number' => $batchNumber,
                'received_date' => $data['received_date'],
                'expiry_date' => $data['expiry_date'],
                'initial_quantity' => $data['initial_quantity'],
                'remaining_quantity' => $data['initial_quantity'],
                'purchase_price' => $data['purchase_price'],
                'selling_price' => $data['selling_price'],
            ]);

            // Perbarui harga master obat
            Medicine::whereKey($batch->medicine_id)->update([
                'purchase_price' => $data['purchase_price'],
                'selling_price' => $data['selling_price'],
            ]);

            StockMovement::create([
                'medicine_id' => $batch->medicine_id,
                'medicine_batch_id' => $batch->id,
                'user_id' => auth()->id(),
                'movement_type' => 'in',
                'quantity' => $batch->initial_quantity,
                'reference_type' => 'initial',
                'reference_id' => $batch->id,
                'notes' => 'Penerimaan stok, kedaluwarsa ' . $batch->expiry_date->format('d-m-Y'),
                'moved_at' => now(),
            ]);

            return $batch;

        }, 5);

        $request->attributes->set('audit_target', 'stok:'.$batch->id.'; medicine:'.$batch->medicine_id);
        return redirect()
            ->route('batches.index')
            ->with(
                'success',
                'Stok masuk berhasil. Tanggal kedaluwarsa: ' . $batch->expiry_date->format('d-m-Y')
            );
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
        $data = $request->validate([
            'medicine_id' => 'required|exists:medicines,id,is_active,1',
            'quantity' => 'required|integer|min:1',
        ]);

        DB::transaction(function () use ($data) {

            $today = now()->toDateString();

            $batches = MedicineBatch::where(
                'medicine_id',
                $data['medicine_id']
            )
                ->where('remaining_quantity', '>', 0)
                ->whereDate('received_date', '<=', $today)
                ->whereDate('expiry_date', '>=', $today)
                ->orderBy('expiry_date')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $totalStok = $batches->sum('remaining_quantity');

            if ($totalStok < $data['quantity']) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'quantity' => 'Stok tersedia tidak mencukupi. Stok saat ini: ' . $totalStok,
                ]);
            }

            $sisaPengeluaran = (int) $data['quantity'];

            foreach ($batches as $batch) {

                if ($sisaPengeluaran <= 0) {
                    break;
                }

                $jumlahDiambil = min(
                    (int) $batch->remaining_quantity,
                    $sisaPengeluaran
                );

                $updated = MedicineBatch::whereKey($batch->id)
                    ->where('remaining_quantity', '>=', $jumlahDiambil)
                    ->decrement(
                        'remaining_quantity',
                        $jumlahDiambil
                    );

                if ($updated !== 1) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'quantity' => 'Stok telah berubah. Silakan ulangi transaksi.',
                    ]);
                }

                StockMovement::create([
                    'medicine_id' => $batch->medicine_id,
                    'medicine_batch_id' => $batch->id,
                    'user_id' => auth()->id(),
                    'movement_type' => 'out',
                    'quantity' => $jumlahDiambil,
                    'reference_type' => 'issue',
                    'reference_id' => $batch->id,
                    'notes' => 'Pengeluaran stok manual menggunakan FEFO',
                    'moved_at' => now(),
                ]);

                $sisaPengeluaran -= $jumlahDiambil;
            }

            if ($sisaPengeluaran > 0) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'quantity' => 'Pengeluaran stok tidak dapat diselesaikan.',
                ]);
            }
        });

        $request->attributes->set('audit_target', 'medicine:'.$data['medicine_id']);
        return redirect()
            ->route('batches.index')
            ->with('success', 'Pengeluaran stok FEFO berhasil dan tercatat.');
    }
}