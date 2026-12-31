<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;


class SaleController extends Controller
{
    // Daftar transaksi penjualan
   // Daftar transaksi penjualan
    public function index(Request $request)
    {
        $isAdmin = auth()->user()->role === 'admin';
        $rules = [
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d',
        ];

        if ($isAdmin) {
            $rules['user_id'] = 'nullable|integer|exists:users,id';
        }
        if ($request->filled('start_date')) {
            $rules['end_date'] .= '|after_or_equal:start_date';
        }

        $data = $request->validate($rules);
        $startDate = $data['start_date'] ?? null;
        $endDate = $data['end_date'] ?? null;
        $userId = $isAdmin ? ($data['user_id'] ?? null) : auth()->id();

        $users = $isAdmin
            ? \App\Models\User::withTrashed()->whereIn('id', Sale::select('user_id'))
                ->orderBy('name')->get(['id', 'name'])
            : collect();

        $sales = Sale::with('user')
            ->when($startDate, fn ($query) => $query->whereDate('sold_at', '>=', $startDate))
            ->when($endDate, fn ($query) => $query->whereDate('sold_at', '<=', $endDate))
            ->when($userId !== null, fn ($query) => $query->where('user_id', $userId))
            ->orderByDesc('sold_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->appends(array_filter([
                'start_date' => $startDate,
                'end_date' => $endDate,
                'user_id' => $isAdmin ? $userId : null,
            ], fn ($value) => $value !== null));

        return view('sales.index', compact('sales', 'users', 'startDate', 'endDate', 'userId'));
    }

    // Form transaksi penjualan
    public function create()
    {
        $today = now()->toDateString();

        $medicines = Medicine::where('is_active', true)
            ->withSum([
                'batches as available_stock' => function ($query) use ($today) {
                    $query
                        ->where('remaining_quantity', '>', 0)
                        ->whereDate('received_date', '<=', $today)
                        ->whereDate('expiry_date', '>=', $today);
                }
            ], 'remaining_quantity')
            ->orderBy('name')
            ->get()
            ->filter(function ($medicine) {
                return ($medicine->available_stock ?? 0) > 0;
            })
            ->values();

        return view('sales.create', compact('medicines'));
    }

    // Detail transaksi penjualan
    public function show(Sale $sale)
    {
        abort_unless(
            auth()->user()->role === 'admin' || (int) $sale->user_id === (int) auth()->id(),
            403,
            'Anda tidak memiliki akses ke transaksi ini.'
        );

        if (request()->boolean('cetak') || ! view()->exists('sales.show')) {
            // Preserve existing print links while using the dedicated receipt route.
            $paper = request()->query('kertas');
            $paper = in_array($paper, ['58', '80'], true) ? $paper : '80';

            return redirect()->route('sales.receipt', ['sale' => $sale, 'paper' => $paper]);
        }

        $sale->load([
            'user',
            'details.medicine',
            'details.medicineBatch',
        ]);

        return view('sales.show', compact('sale'));
    }

    // Nota thermal: read-only, without customer or payment dependencies.
    public function receipt(Sale $sale, string $paper = '80')
    {
        abort_unless(
            auth()->user()->role === 'admin' || (int) $sale->user_id === (int) auth()->id(),
            403,
            'Anda tidak memiliki akses ke transaksi ini.'
        );

        $sale->load(['user', 'details.medicine']);

        return view('sales.nota', compact('sale', 'paper'));
    }

    // Simpan transaksi penjualan menggunakan FEFO
    public function store(Request $request)
    {
        $data = $request->validate([
            'items' => 'required|array|min:1|max:100',
            'items.*.medicine_id' => 'required|integer|distinct|exists:medicines,id,is_active,1',
            'items.*.quantity' => 'required|integer|min:1|max:100000',
            'notes' => 'nullable|string|max:1000',
        ]);

        $sale = DB::transaction(function () use ($data) {

            $now = now();
            $today = $now->toDateString();

            $sale = Sale::create([
                'invoice_number' => 'INV-' .
                    $now->format('Ymd-His') . '-' . Str::uuid(),
                'user_id' => auth()->id(),
                'subtotal' => 0,
                'discount' => 0,
                'total' => 0,
                'status' => 'selesai',
                'sold_at' => $now,
                'notes' => $data['notes'] ?? null,
            ]);

            $subtotalCents = 0;

            foreach ($data['items'] as $item) {

                $medicine = Medicine::whereKey(
                    $item['medicine_id']
                )->where('is_active', true)->first();

                if (!$medicine) {
                    throw ValidationException::withMessages([
                        'items' => 'Produk tidak tersedia.',
                    ]);
                }

                $batches = MedicineBatch::where(
                    'medicine_id',
                    $medicine->id
                )
                    ->where('remaining_quantity', '>', 0)
                    ->whereDate('received_date', '<=', $today)
                    ->whereDate('expiry_date', '>=', $today)
                    ->orderBy('expiry_date')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $quantity = (int) $item['quantity'];

                $available = $batches->sum('remaining_quantity');

                if ($available < $quantity) {
                    throw ValidationException::withMessages([
                        'items' => 'Stok ' . $medicine->name .
                            ' tidak mencukupi. Tersedia: ' . $available,
                    ]);
                }

                $remaining = $quantity;

                foreach ($batches as $batch) {

                    if ($remaining <= 0) {
                        break;
                    }

                    $take = min(
                        (int) $batch->remaining_quantity,
                        $remaining
                    );

                    $updated = MedicineBatch::whereKey($batch->id)
                        ->where('remaining_quantity', '>=', $take)
                        ->decrement('remaining_quantity', $take);

                    if ($updated !== 1) {
                        throw ValidationException::withMessages([
                            'items' => 'Stok berubah. Silakan ulangi transaksi.',
                        ]);
                    }

                    $unitPriceCents = (int) round(
                        (float) $batch->selling_price * 100
                    );

                    $lineTotalCents = $unitPriceCents * $take;

                    $sale->details()->create([
                        'medicine_id' => $medicine->id,
                        'medicine_batch_id' => $batch->id,
                        'quantity' => $take,
                        'unit_price' => $batch->selling_price,
                        'cost_price' => $batch->purchase_price,
                        'discount' => 0,
                        'line_total' => $lineTotalCents / 100,
                    ]);

                    StockMovement::create([
                        'medicine_id' => $medicine->id,
                        'medicine_batch_id' => $batch->id,
                        'user_id' => auth()->id(),
                        'movement_type' => 'out',
                        'quantity' => $take,
                        'reference_type' => 'sale',
                        'reference_id' => $sale->id,
                        'notes' => 'Penjualan ' . $sale->invoice_number,
                        'moved_at' => $now,
                    ]);

                    $subtotalCents += $lineTotalCents;
                    $remaining -= $take;
                }

                if ($remaining > 0) {
                    throw ValidationException::withMessages([
                        'items' => 'Penjualan tidak dapat diselesaikan.',
                    ]);
                }
            }

            $sale->update([
                'subtotal' => $subtotalCents / 100,
                'total' => $subtotalCents / 100,
            ]);

            return $sale;
        });

        $request->attributes->set('audit_target', 'sale:'.$sale->id);
        return redirect()
            ->route('sales.show', $sale)
            ->with('success', 'Penjualan berhasil disimpan.');
    }

}
