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

        // Read only sellable batches, in exactly the same FEFO order used when saving.
        // Both available stock and the displayed price tiers come from this result.
        $medicines = Medicine::where('is_active', true)
            ->with(['batches' => function ($query) use ($today) {
                $this->sellableBatches($query, $today)
                    ->select(['id', 'medicine_id', 'remaining_quantity', 'selling_price']);
            }])
            ->orderBy('name')
            ->get()
            ->filter(fn ($medicine) => $medicine->batches->isNotEmpty())
            ->values();

        $priceTiers = [];
        foreach ($medicines as $medicine) {
            $medicine->available_stock = (int) $medicine->batches->sum('remaining_quantity');
            $tiers = [];
            foreach ($medicine->batches as $batch) {
                $price = $this->priceInCents($batch->selling_price);
                $quantity = (int) $batch->remaining_quantity;
                $last = count($tiers) - 1;
                if ($last >= 0 && $tiers[$last]['price_cents'] === $price) {
                    $tiers[$last]['quantity'] += $quantity;
                } else {
                    $tiers[] = ['quantity' => $quantity, 'price_cents' => $price];
                }
            }
            $priceTiers[$medicine->id] = $tiers;
            // Do not serialize full batch data (including purchase costs) into the page.
            $medicine->unsetRelation('batches');
        }

        return view('sales.create', compact('medicines', 'priceTiers'));
    }

    private function sellableBatches($query, string $today)
    {
        return $query->where('remaining_quantity', '>', 0)
            ->whereDate('received_date', '<=', $today)
            ->whereDate('expiry_date', '>=', $today)
            ->orderBy('expiry_date')
            ->orderBy('id');
    }

    private function priceInCents($value): int
    {
        return (int) round((float) $value * 100);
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
            'quoted_total_cents' => 'nullable|integer|min:0|max:99999999999999',
            'cash_preview' => 'nullable|numeric|decimal:0,2|min:0|max:999999999999.99',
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

                $batches = $this->sellableBatches(
                    MedicineBatch::where('medicine_id', $medicine->id),
                    $today
                )->lockForUpdate()->get();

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

                    $unitPriceCents = $this->priceInCents($batch->selling_price);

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

            // Recompute against stock inside the transaction. Never accept the displayed
            // quote as the sale price. A changed FEFO allocation is reviewed before saving.
            if (isset($data['quoted_total_cents']) && (int) $data['quoted_total_cents'] !== $subtotalCents) {
                throw ValidationException::withMessages([
                    'quoted_total_cents' => 'Harga atau alokasi stok berubah. Tinjau kembali total keranjang sebelum menyimpan. Total saat ini: Rp '
                        .number_format($subtotalCents / 100, 2, ',', '.').'.',
                ]);
            }
            $cashCents = isset($data['cash_preview']) ? $this->priceInCents($data['cash_preview']) : null;
            if ($cashCents !== null && $cashCents < $subtotalCents) {
                throw ValidationException::withMessages([
                    'cash_preview' => 'Uang diterima kurang dari total penjualan. Periksa kembali jumlah uang.',
                ]);
            }
            // Store only explicitly entered cash in the existing sales columns.
            // Never trust a client-supplied change amount or create payment records.
            $cash = $cashCents === null ? [] : [
                'paid_amount' => $cashCents / 100,
                'change_amount' => ($cashCents - $subtotalCents) / 100,
                'payment_method' => Sale::CASH_RECEIPT_METHOD,
            ];
            $sale->update([
                'subtotal' => $subtotalCents / 100,
                'total' => $subtotalCents / 100,
            ] + $cash);

            return $sale;
        });

        $request->attributes->set('audit_target', 'sale:'.$sale->id);
        return redirect()
            ->route('sales.show', $sale)
            ->with('success', 'Penjualan berhasil disimpan.');
    }

}
