<?php

namespace App\Http\Controllers;

use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleAdminController extends Controller
{
    public function edit(Sale $sale)
    {
        $this->authorizeAdmin();
        $this->assertEditable($sale);

        $sale->load('details');
        $soldDate = $sale->sold_at->toDateString();
        $quantities = $sale->details->groupBy('medicine_id')
            ->map(fn ($lines) => (int) $lines->sum('quantity'));

        $medicines = Medicine::query()
            ->where(function ($query) use ($quantities) {
                $query->where('is_active', true)
                    ->orWhereIn('id', $quantities->keys()->all());
            })
            ->withSum([
                'batches as available_stock' => function ($query) use ($soldDate) {
                    $query->where('remaining_quantity', '>', 0)
                        ->whereDate('received_date', '<=', $soldDate)
                        ->whereDate('expiry_date', '>=', $soldDate);
                },
            ], 'remaining_quantity')
            ->orderBy('name')
            ->get()
            ->map(function ($medicine) use ($quantities) {
                $existing = (int) $quantities->get($medicine->id, 0);
                $extra = $medicine->is_active ? (int) $medicine->available_stock : 0;
                $medicine->available_stock = $existing + $extra;
                return $medicine;
            })
            ->filter(fn ($medicine) => $medicine->available_stock > 0)
            ->values();

        $initialItems = $quantities->map(
            fn ($quantity, $medicineId) => [
                'medicine_id' => $medicineId,
                'quantity' => $quantity,
            ]
        )->values()->all();

        return view('sales.create', compact('sale', 'medicines', 'initialItems'));
    }

    public function update(Request $request, Sale $sale)
    {
        $this->authorizeAdmin();

        $data = $request->validate([
            'revision' => 'required|integer|min:0',
            'items' => 'required|array|min:1|max:100',
            'items.*.medicine_id' => 'required|integer|distinct|exists:medicines,id',
            'items.*.quantity' => 'required|integer|min:1|max:100000',
            'notes' => 'nullable|string|max:1000',
            'cash_preview' => 'nullable|numeric|decimal:0,2|min:0|max:999999999999.99',
        ]);

        DB::transaction(function () use ($sale, $data) {
            $current = $this->claim($sale, (int) $data['revision']);
            $current->load('details');
            $this->assertEditable($current);
            $this->assertConsistentDetails($current);

            $desired = collect($data['items'])->mapWithKeys(
                fn ($item) => [(int) $item['medicine_id'] => (int) $item['quantity']]
            );
            $existing = $current->details->groupBy('medicine_id');
            $now = now();

            // Release only quantities no longer sold, to the exact original batch.
            // Latest detail allocations are reversed first.
            foreach ($existing as $medicineId => $lines) {
                $reduction = (int) $lines->sum('quantity') - (int) $desired->get($medicineId, 0);
                foreach ($lines->sortByDesc('id') as $line) {
                    if ($reduction <= 0) {
                        break;
                    }

                    $giveBack = min($reduction, (int) $line->quantity);
                    $this->restoreStock($current, $line, $giveBack, $now, 'Edit: pengembalian');

                    $left = (int) $line->quantity - $giveBack;
                    if ($left === 0) {
                        $line->delete();
                    } else {
                        $line->update([
                            'quantity' => $left,
                            'line_total' => $this->cents($line->unit_price) * $left / 100,
                        ]);
                    }
                    $reduction -= $giveBack;
                }
            }

            // Additional quantities use FEFO and the currently available balance.
            // The batch must have been valid on the original sale date.
            foreach ($desired as $medicineId => $quantity) {
                // The reduction loop may have mutated Eloquent detail objects.
                // Read the current persisted quantity instead.
                $persistedQuantity = (int) $current->details()
                    ->where('medicine_id', $medicineId)->sum('quantity');
                $needed = $quantity - $persistedQuantity;
                if ($needed > 0) {
                    $this->allocateExtra($current, $medicineId, $needed, $now);
                }
            }

            $subtotal = $current->details()->get()->sum(
                fn ($line) => $this->cents($line->line_total)
            );

            $current->update([
                'subtotal' => $subtotal / 100,
                'total' => $subtotal / 100,
                'notes' => $data['notes'] ?? null,
            ] + $this->cashFieldsForTotal($current, $subtotal, $data['cash_preview'] ?? null));
            $current->forceFill(['last_edited_by' => auth()->id()])->save();
        }, 3);

        return redirect()->route('sales.index')
            ->with('success', 'Transaksi berhasil diubah. Stok obat telah disesuaikan.');
    }

    public function destroy(Request $request, Sale $sale)
    {
        $this->authorizeAdmin();
        $data = $request->validate(['revision' => 'required|integer|min:0']);

        DB::transaction(function () use ($sale, $data) {
            $current = $this->claim($sale, (int) $data['revision']);
            $current->load('details');
            $this->assertConsistentDetails($current);
            $now = now();

            foreach ($current->details as $line) {
                $this->restoreStock($current, $line, (int) $line->quantity, $now, 'Hapus: pengembalian');
            }

            // Soft delete: retain invoice and its original details for audit.
            $current->forceFill(['deleted_by' => auth()->id()])->save();
            $current->delete();
        }, 3);

        return redirect()->route('sales.index')
            ->with('success', 'Transaksi berhasil dihapus. Stok telah dikembalikan ke batch asal.');
    }

    // Koreksi jumlah pada baris detail tertentu, tanpa mengubah item lain.
    public function updateItem(Request $request, Sale $sale, int $detail)
    {
        $this->authorizeAdmin();
        $data = $request->validate([
            'revision' => 'required|integer|min:0',
            'quantity' => 'required|integer|min:1|max:100000',
        ]);

        $newRows = DB::transaction(function () use ($sale, $detail, $data) {
            $current = $this->claim($sale, (int) $data['revision']);
            $current->load('details');
            $this->assertEditable($current);
            $this->assertConsistentDetails($current);

            // Scope terhadap transaksi: ID baris dari transaksi lain tidak dapat dipakai.
            $line = $current->details()->findOrFail($detail);
            $before = (int) $line->quantity;
            $after = (int) $data['quantity'];
            $now = now();

            if ($after < $before) {
                $this->restoreStock(
                    $current, $line, $before - $after, $now,
                    'Edit item #' . $detail . ': pengembalian'
                );
                $line->update([
                    'quantity' => $after,
                    'line_total' => $this->cents($line->unit_price) * $after / 100,
                ]);
            } elseif ($after > $before) {
                // FEFO sesuai tanggal transaksi asli. Pertahankan harga historis.
                $this->allocateExtra(
                    $current, (int) $line->medicine_id, $after - $before, $now, $line
                );
            }

            $this->refreshItemTotals($current);

            return $current->details()->count() > $current->details->count();
        }, 3);

        $message = 'Jumlah item berhasil dikoreksi. Total dan stok sudah disesuaikan.';
        if ($newRows) {
            $message .= ' Tambahan dari batch atau harga berbeda tercatat pada baris baru.';
        }

        return redirect()->route('sales.show', $sale)->with('success', $message);
    }

    public function destroyItem(Request $request, Sale $sale, int $detail)
    {
        $this->authorizeAdmin();
        $data = $request->validate([
            'revision' => 'required|integer|min:0',
        ]);

        DB::transaction(function () use ($sale, $detail, $data) {
            $current = $this->claim($sale, (int) $data['revision']);
            $current->load('details');
            $this->assertEditable($current);
            $this->assertConsistentDetails($current);

            $line = $current->details()->findOrFail($detail);

            // Transaksi tidak boleh menjadi kosong. Gunakan hapus transaksi untuk item terakhir.
            if ($current->details->count() <= 1) {
                throw ValidationException::withMessages([
                    'items' => 'Item terakhir tidak dapat dihapus sendiri. Gunakan Hapus Transaksi dari daftar penjualan.',
                ]);
            }

            $this->restoreStock(
                $current, $line, (int) $line->quantity, now(),
                'Hapus item #' . $detail . ': pengembalian'
            );
            $line->delete();
            $this->refreshItemTotals($current);
        }, 3);

        return redirect()->route('sales.show', $sale)
            ->with('success', 'Item dihapus. Stok kembali ke batch asal dan total penjualan diperbarui.');
    }

    private function refreshItemTotals(Sale $sale): void
    {
        $subtotalCents = $sale->details()->get()->sum(
            fn ($line) => $this->cents($line->line_total)
        );

        $sale->forceFill([
            'subtotal' => $subtotalCents / 100,
            'total' => $subtotalCents / 100,
            'last_edited_by' => auth()->id(),
        ] + $this->cashFieldsForTotal($sale, $subtotalCents))->save();
    }

    private function cashFieldsForTotal(Sale $sale, int $totalCents, $correctedCash = null): array
    {
        if (!$sale->hasEditableReceiptCash()) {
            if ($correctedCash !== null) {
                throw ValidationException::withMessages([
                    'cash_preview' => 'Uang diterima hanya dapat dikoreksi pada transaksi dengan tunai tercatat.',
                ]);
            }

            return [];
        }

        $cashCents = $this->cents($correctedCash ?? $sale->paid_amount);
        if ($cashCents < $totalCents) {
            throw ValidationException::withMessages([
                'cash_preview' => 'Uang diterima kurang dari total baru. Gunakan Edit Transaksi untuk mengoreksi uang diterima.',
            ]);
        }

        return [
            'paid_amount' => $cashCents / 100,
            'change_amount' => ($cashCents - $totalCents) / 100,
        ];
    }

    private function authorizeAdmin(): void
    {
        abort_unless(auth()->user()?->role === 'admin', 403);
    }

    private function claim(Sale $sale, int $revision): Sale
    {
        // First transaction statement is a guarded write (important for SQLite).
        // Concurrent, repeated, or stale requests cannot restore the same stock twice.
        $updated = Sale::query()
            ->whereKey($sale->id)
            ->where('revision', $revision)
            ->whereIn('status', ['selesai', 'completed'])
            ->increment('revision');

        abort_unless($updated === 1, 409, 'Transaksi telah berubah atau tidak aktif. Buka ulang daftar transaksi.');

        return Sale::query()->lockForUpdate()->findOrFail($sale->id);
    }

    private function assertEditable(Sale $sale): void
    {
        abort_unless(in_array($sale->status, ['selesai', 'completed'], true), 409, 'Transaksi tidak aktif.');

        // Recalculate change only for valid cash from this sale form.
        // Do not silently change a legacy transaction's discount/payment data.
        if ($this->cents($sale->discount) !== 0
            || ($sale->hasReceiptCash() && !$sale->hasEditableReceiptCash())
            || $sale->details()->where('discount', '!=', 0)->exists()) {
            throw ValidationException::withMessages([
                'items' => 'Transaksi lama dengan diskon atau pembayaran tidak dapat diedit otomatis.',
            ]);
        }
    }

    private function assertConsistentDetails(Sale $sale): void
    {
        if ($sale->details->isEmpty() || $sale->details->contains(
            fn ($line) => !$line->medicine_batch_id || (int) $line->quantity <= 0
        )) {
            throw ValidationException::withMessages([
                'items' => 'Detail batch transaksi tidak lengkap. Stok tidak diubah.',
            ]);
        }
    }

    private function restoreStock(Sale $sale, $line, int $quantity, $now, string $action): void
    {
        // Do not restore to a random batch, or inflate above the received quantity.
        $updated = MedicineBatch::query()
            ->whereKey($line->medicine_batch_id)
            ->where('medicine_id', $line->medicine_id)
            ->whereRaw('remaining_quantity + ? <= initial_quantity', [$quantity])
            ->increment('remaining_quantity', $quantity);

        if ($updated !== 1) {
            throw ValidationException::withMessages([
                'items' => 'Batch asal tidak ditemukan atau saldo stok tidak konsisten. Perubahan dibatalkan.',
            ]);
        }

        $this->movement($sale, (int) $line->medicine_id, (int) $line->medicine_batch_id,
            'in', $quantity, $now, $action);
    }

    private function allocateExtra(Sale $sale, int $medicineId, int $quantity, $now, ?SaleDetail $targetLine = null): void
    {
        $medicine = Medicine::query()->whereKey($medicineId)->where('is_active', true)->first();
        if (!$medicine) {
            throw ValidationException::withMessages(['items' => 'Obat tambahan tidak aktif atau tidak tersedia.']);
        }

        $soldDate = $sale->sold_at->toDateString();
        $batches = MedicineBatch::query()
            ->where('medicine_id', $medicineId)
            ->where('remaining_quantity', '>', 0)
            ->whereDate('received_date', '<=', $soldDate)
            ->whereDate('expiry_date', '>=', $soldDate)
            ->orderBy('expiry_date')->orderBy('id')
            ->lockForUpdate()->get();

        if ((int) $batches->sum('remaining_quantity') < $quantity) {
            throw ValidationException::withMessages([
                'items' => 'Stok yang memenuhi tanggal penjualan tidak cukup untuk ' . $medicine->name . '.',
            ]);
        }

        foreach ($batches as $batch) {
            if ($quantity <= 0) {
                break;
            }
            $take = min($quantity, (int) $batch->remaining_quantity);
            $updated = MedicineBatch::query()->whereKey($batch->id)
                ->where('remaining_quantity', '>=', $take)
                ->decrement('remaining_quantity', $take);

            if ($updated !== 1) {
                throw ValidationException::withMessages(['items' => 'Stok berubah. Silakan ulangi transaksi.']);
            }

            // Merge only into the selected row when batch and historical prices match.
            // A different batch or price is a new line, so other original rows stay unchanged.
            if ($targetLine !== null
                && (int) $targetLine->medicine_batch_id === (int) $batch->id
                && $this->cents($targetLine->unit_price) === $this->cents($batch->selling_price)
                && $this->cents($targetLine->cost_price) === $this->cents($batch->purchase_price)) {
                $newQuantity = (int) $targetLine->quantity + $take;
                $targetLine->update([
                    'quantity' => $newQuantity,
                    'line_total' => $this->cents($targetLine->unit_price) * $newQuantity / 100,
                ]);
            } else {
                $sale->details()->create([
                    'medicine_id' => $medicineId,
                    'medicine_batch_id' => $batch->id,
                    'quantity' => $take,
                    'unit_price' => $batch->selling_price,
                    'cost_price' => $batch->purchase_price,
                    'discount' => 0,
                    'line_total' => $this->cents($batch->selling_price) * $take / 100,
                ]);
            }

            $action = $targetLine
                ? 'Edit item #' . $targetLine->id . ': tambahan'
                : 'Edit: tambahan';
            $this->movement($sale, $medicineId, (int) $batch->id, 'out', $take, $now, $action);
            $quantity -= $take;
        }
        if ($quantity !== 0) {
            throw ValidationException::withMessages(['items' => 'Stok tidak mencukupi.']);
        }
    }

    private function movement(Sale $sale, int $medicineId, int $batchId, string $type, int $quantity, $now, string $action): void
    {
        StockMovement::create([
            'medicine_id' => $medicineId,
            'medicine_batch_id' => $batchId,
            'user_id' => auth()->id(),
            'movement_type' => $type,
            'quantity' => $quantity,
            'reference_type' => 'sale',
            'reference_id' => $sale->id,
            'notes' => $action . ' penjualan ' . $sale->invoice_number,
            'moved_at' => $now,
        ]);
    }

    private function cents($amount): int
    {
        return (int) round((float) $amount * 100);
    }
}
