#!/usr/bin/env python3
# Patch per item penjualan khusus admin. Tidak membuka database.

METHODS = "    // Koreksi jumlah pada baris detail tertentu, tanpa mengubah item lain.\n    public function updateItem(Request $request, Sale $sale, int $detail)\n    {\n        $this->authorizeAdmin();\n        $data = $request->validate([\n            'revision' => 'required|integer|min:0',\n            'quantity' => 'required|integer|min:1|max:100000',\n        ]);\n\n        $newRows = DB::transaction(function () use ($sale, $detail, $data) {\n            $current = $this->claim($sale, (int) $data['revision']);\n            $current->load('details');\n            $this->assertEditable($current);\n            $this->assertConsistentDetails($current);\n\n            // Scope terhadap transaksi: ID baris dari transaksi lain tidak dapat dipakai.\n            $line = $current->details()->findOrFail($detail);\n            $before = (int) $line->quantity;\n            $after = (int) $data['quantity'];\n            $now = now();\n\n            if ($after < $before) {\n                $this->restoreStock(\n                    $current, $line, $before - $after, $now,\n                    'Edit item #' . $detail . ': pengembalian'\n                );\n                $line->update([\n                    'quantity' => $after,\n                    'line_total' => $this->cents($line->unit_price) * $after / 100,\n                ]);\n            } elseif ($after > $before) {\n                // FEFO sesuai tanggal transaksi asli. Pertahankan harga historis.\n                $this->allocateExtra(\n                    $current, (int) $line->medicine_id, $after - $before, $now, $line\n                );\n            }\n\n            $this->refreshItemTotals($current);\n\n            return $current->details()->count() > $current->details->count();\n        }, 3);\n\n        $message = 'Jumlah item berhasil dikoreksi. Total dan stok sudah disesuaikan.';\n        if ($newRows) {\n            $message .= ' Tambahan dari batch atau harga berbeda tercatat pada baris baru.';\n        }\n\n        return redirect()->route('sales.show', $sale)->with('success', $message);\n    }\n\n    public function destroyItem(Request $request, Sale $sale, int $detail)\n    {\n        $this->authorizeAdmin();\n        $data = $request->validate([\n            'revision' => 'required|integer|min:0',\n        ]);\n\n        DB::transaction(function () use ($sale, $detail, $data) {\n            $current = $this->claim($sale, (int) $data['revision']);\n            $current->load('details');\n            $this->assertEditable($current);\n            $this->assertConsistentDetails($current);\n\n            $line = $current->details()->findOrFail($detail);\n\n            // Transaksi tidak boleh menjadi kosong. Gunakan hapus transaksi untuk item terakhir.\n            if ($current->details->count() <= 1) {\n                throw ValidationException::withMessages([\n                    'items' => 'Item terakhir tidak dapat dihapus sendiri. Gunakan Hapus Transaksi dari daftar penjualan.',\n                ]);\n            }\n\n            $this->restoreStock(\n                $current, $line, (int) $line->quantity, now(),\n                'Hapus item #' . $detail . ': pengembalian'\n            );\n            $line->delete();\n            $this->refreshItemTotals($current);\n        }, 3);\n\n        return redirect()->route('sales.show', $sale)\n            ->with('success', 'Item dihapus. Stok kembali ke batch asal dan total penjualan diperbarui.');\n    }\n\n    private function refreshItemTotals(Sale $sale): void\n    {\n        $subtotalCents = $sale->details()->get()->sum(\n            fn ($line) => $this->cents($line->line_total)\n        );\n\n        $sale->forceFill([\n            'subtotal' => $subtotalCents / 100,\n            'total' => $subtotalCents / 100,\n            'last_edited_by' => auth()->id(),\n        ])->save();\n    }\n\n"

ACTIONS = '                                @if($canEditItems)\n                                    <td>\n                                        <div class="d-flex flex-wrap gap-2 align-items-center">\n                                            <form method="POST"\n                                                  action="{{ route(\'sales.items.update\', [\'sale\' => $sale, \'detail\' => $detail->id]) }}"\n                                                  class="d-flex gap-1 align-items-center"\n                                                  data-item-edit\n                                                  onsubmit="return confirm(\'Simpan koreksi jumlah item ini? Stok dan total penjualan akan disesuaikan.\');">\n                                                @csrf\n                                                @method(\'PUT\')\n                                                <input type="hidden" name="revision" value="{{ $sale->revision }}">\n                                                <input type="number"\n                                                       name="quantity"\n                                                       value="{{ $detail->quantity }}"\n                                                       min="1" max="100000" step="1"\n                                                       class="form-control form-control-sm"\n                                                       style="width: 85px"\n                                                       aria-label="Jumlah baru {{ $detail->medicine?->name ?? \'obat\' }} batch {{ $detail->medicineBatch?->batch_number ?? \'-\' }}"\n                                                       required>\n                                                <button type="submit" class="btn btn-sm btn-outline-warning">\n                                                    <i class="bi bi-pencil-square"></i> Edit\n                                                </button>\n                                            </form>\n\n                                            @if($sale->details->count() > 1)\n                                                <form method="POST"\n                                                      action="{{ route(\'sales.items.destroy\', [\'sale\' => $sale, \'detail\' => $detail->id]) }}"\n                                                      class="d-inline" data-item-delete\n                                                      onsubmit="return confirm(\'Hapus item ini? Jumlahnya akan dikembalikan ke batch asal.\');">\n                                                    @csrf\n                                                    @method(\'DELETE\')\n                                                    <input type="hidden" name="revision" value="{{ $sale->revision }}">\n                                                    <button type="submit" class="btn btn-sm btn-outline-danger">\n                                                        <i class="bi bi-trash"></i> Hapus\n                                                    </button>\n                                                </form>\n                                            @else\n                                                <span class="text-muted small">Item terakhir: hapus dari daftar transaksi.</span>\n                                            @endif\n                                        </div>\n                                    </td>\n                                @endif\n'

TESTS = "<?php\n\nnamespace Tests\\Feature;\n\nuse App\\Models\\Sale;\nuse App\\Models\\User;\nuse Illuminate\\Foundation\\Testing\\RefreshDatabase;\nuse Illuminate\\Support\\Facades\\DB;\nuse Tests\\TestCase;\n\nclass SaleItemCorrectionTest extends TestCase\n{\n    use RefreshDatabase;\n\n    private User $admin;\n    private User $cashier;\n    private Sale $sale;\n    private int $medicine;\n    private int $batchA;\n    private int $batchB;\n    private int $lineA;\n    private int $lineB;\n\n    protected function setUp(): void\n    {\n        parent::setUp();\n        $this->admin = User::factory()->create(['role' => 'admin']);\n        $this->cashier = User::factory()->create(['role' => 'kasir']);\n        $category = DB::table('categories')->insertGetId(['name' => 'Kategori tes item']);\n        $this->medicine = DB::table('medicines')->insertGetId([\n            'medicine_code' => 'ITEM-1', 'category_id' => $category,\n            'name' => 'Obat tes item', 'unit' => 'pcs',\n            'purchase_price' => 500, 'selling_price' => 1000,\n            'minimum_stock' => 1, 'is_active' => true,\n        ]);\n        // Same drug has two original sale rows in different batches.\n        $this->batchA = $this->batch('1', 10, 6, 1000, 10);\n        $this->batchB = $this->batch('2', 8, 5, 1500, 20);\n        $this->sale = Sale::create([\n            'invoice_number' => 'INV-ITEM-TEST', 'user_id' => $this->cashier->id,\n            'subtotal' => 8500, 'discount' => 0, 'total' => 8500,\n            'status' => 'selesai', 'sold_at' => now()->subDay(),\n            'notes' => 'Catatan asli',\n        ]);\n        $this->lineA = $this->line($this->sale, $this->batchA, 4, 1000);\n        $this->lineB = $this->line($this->sale, $this->batchB, 3, 1500);\n        $this->sale->refresh();\n    }\n\n    private function batch(string $number, int $initial, int $remaining, int $price, int $expiry): int\n    {\n        return DB::table('medicine_batches')->insertGetId([\n            'medicine_id' => $this->medicine, 'batch_number' => $number,\n            'received_date' => now()->subDays(10)->toDateString(),\n            'expiry_date' => now()->addDays($expiry)->toDateString(),\n            'initial_quantity' => $initial, 'remaining_quantity' => $remaining,\n            'purchase_price' => 500, 'selling_price' => $price,\n        ]);\n    }\n\n    private function line(Sale $sale, int $batch, int $quantity, int $price): int\n    {\n        return $sale->details()->create([\n            'medicine_id' => $this->medicine, 'medicine_batch_id' => $batch,\n            'quantity' => $quantity, 'unit_price' => $price, 'cost_price' => 500,\n            'discount' => 0, 'line_total' => $quantity * $price,\n        ])->id;\n    }\n\n    private function url(string $name, int $detail, ?Sale $sale = null): string\n    {\n        return route($name, ['sale' => $sale ?? $this->sale, 'detail' => $detail]);\n    }\n\n    private function stock(int $a, int $b): void\n    {\n        $this->assertDatabaseHas('medicine_batches', ['id' => $this->batchA, 'remaining_quantity' => $a]);\n        $this->assertDatabaseHas('medicine_batches', ['id' => $this->batchB, 'remaining_quantity' => $b]);\n    }\n\n    public function test_admin_reduces_exact_row_and_retains_other_batch(): void\n    {\n        $this->actingAs($this->admin);\n        $this->get(route('sales.show', $this->sale))->assertOk()\n            ->assertSee('data-item-edit', false)->assertSee('data-item-delete', false);\n\n        $this->put($this->url('sales.items.update', $this->lineA), ['revision' => 0, 'quantity' => 2])\n            ->assertRedirect(route('sales.show', $this->sale));\n        $this->stock(8, 5);\n        $this->assertDatabaseHas('sale_details', ['id' => $this->lineA, 'quantity' => 2, 'line_total' => 2000]);\n        $this->assertDatabaseHas('sale_details', ['id' => $this->lineB, 'quantity' => 3, 'line_total' => 4500]);\n        $this->assertDatabaseHas('sales', [\n            'id' => $this->sale->id, 'revision' => 1, 'subtotal' => 6500, 'total' => 6500,\n            'notes' => 'Catatan asli', 'user_id' => $this->cashier->id, 'last_edited_by' => $this->admin->id,\n        ]);\n        $this->assertDatabaseHas('stock_movements', [\n            'reference_id' => $this->sale->id, 'medicine_batch_id' => $this->batchA,\n            'user_id' => $this->admin->id, 'movement_type' => 'in', 'quantity' => 2,\n        ]);\n        $this->get(route('sales.show', $this->sale))->assertOk();\n        $this->get(route('sales.receipt', ['sale' => $this->sale, 'paper' => '58']))->assertOk();\n    }\n\n    public function test_increase_applies_fefo_and_creates_extra_row_if_batch_differs(): void\n    {\n        $late = $this->batch('3', 20, 20, 900, 5);\n        DB::table('medicine_batches')->where('id', $late)->update(['received_date' => now()->toDateString()]);\n        // +7: first 6 from A, then 1 from B. Late receipt is excluded.\n        $this->actingAs($this->admin)->put(\n            $this->url('sales.items.update', $this->lineA), ['revision' => 0, 'quantity' => 11]\n        )->assertRedirect(route('sales.show', $this->sale));\n        $this->stock(0, 4);\n        $this->assertDatabaseHas('medicine_batches', ['id' => $late, 'remaining_quantity' => 20]);\n        $this->assertDatabaseHas('sale_details', ['id' => $this->lineA, 'quantity' => 10, 'line_total' => 10000]);\n        $this->assertDatabaseHas('sale_details', ['id' => $this->lineB, 'quantity' => 3, 'line_total' => 4500]);\n        $this->assertDatabaseHas('sale_details', [\n            'sale_id' => $this->sale->id, 'medicine_batch_id' => $this->batchB, 'quantity' => 1, 'line_total' => 1500,\n        ]);\n        $this->assertDatabaseHas('sales', ['id' => $this->sale->id, 'total' => 16000, 'revision' => 1]);\n    }\n\n    public function test_increase_with_new_batch_price_keeps_historical_price(): void\n    {\n        DB::table('medicine_batches')->where('id', $this->batchA)->update(['selling_price' => 1200]);\n        $this->actingAs($this->admin)->put(\n            $this->url('sales.items.update', $this->lineA), ['revision' => 0, 'quantity' => 5]\n        )->assertRedirect(route('sales.show', $this->sale));\n        $this->stock(5, 5);\n        $this->assertDatabaseHas('sale_details', ['id' => $this->lineA, 'quantity' => 4, 'unit_price' => 1000]);\n        $this->assertDatabaseHas('sale_details', [\n            'sale_id' => $this->sale->id, 'medicine_batch_id' => $this->batchA, 'quantity' => 1, 'unit_price' => 1200,\n        ]);\n        $this->assertDatabaseHas('sales', ['id' => $this->sale->id, 'total' => 9700]);\n    }\n\n    public function test_insufficient_stock_rolls_back_everything(): void\n    {\n        $this->actingAs($this->admin)->from(route('sales.show', $this->sale))\n            ->put($this->url('sales.items.update', $this->lineA), ['revision' => 0, 'quantity' => 100])\n            ->assertSessionHasErrors('items');\n        $this->stock(6, 5);\n        $this->assertDatabaseHas('sale_details', ['id' => $this->lineA, 'quantity' => 4]);\n        $this->assertDatabaseHas('sales', ['id' => $this->sale->id, 'revision' => 0, 'total' => 8500]);\n        $this->assertDatabaseCount('stock_movements', 0);\n    }\n\n    public function test_delete_one_row_and_reject_last_item_and_repeated_delete(): void\n    {\n        $this->actingAs($this->admin);\n        $this->delete($this->url('sales.items.destroy', $this->lineA), ['revision' => 0])\n            ->assertRedirect(route('sales.show', $this->sale));\n        $this->stock(10, 5);\n        $this->assertDatabaseMissing('sale_details', ['id' => $this->lineA]);\n        $this->assertDatabaseHas('sale_details', ['id' => $this->lineB, 'quantity' => 3]);\n        $this->assertDatabaseHas('sales', ['id' => $this->sale->id, 'total' => 4500, 'revision' => 1, 'deleted_at' => null]);\n        $this->delete($this->url('sales.items.destroy', $this->lineA), ['revision' => 1])->assertNotFound();\n        $this->from(route('sales.show', $this->sale))\n            ->delete($this->url('sales.items.destroy', $this->lineB), ['revision' => 1])\n            ->assertSessionHasErrors('items');\n        $this->stock(10, 5);\n        $this->assertDatabaseHas('sales', ['id' => $this->sale->id, 'revision' => 1]);\n        $this->assertDatabaseCount('stock_movements', 1);\n    }\n\n    public function test_cashier_cannot_edit_or_delete_own_item(): void\n    {\n        $this->actingAs($this->cashier);\n        $this->get(route('sales.show', $this->sale))->assertOk()\n            ->assertDontSee('data-item-edit', false)->assertDontSee('data-item-delete', false);\n        $this->put($this->url('sales.items.update', $this->lineA), ['revision' => 0, 'quantity' => 2])->assertForbidden();\n        $this->delete($this->url('sales.items.destroy', $this->lineA), ['revision' => 0])->assertForbidden();\n        $this->stock(6, 5);\n    }\n\n    public function test_another_sale_cannot_be_used_with_item_id(): void\n    {\n        $other = Sale::create([\n            'invoice_number' => 'INV-ITEM-OTHER', 'user_id' => $this->cashier->id,\n            'subtotal' => 1000, 'total' => 1000, 'status' => 'selesai', 'sold_at' => now(),\n        ]);\n        $otherLine = $this->line($other, $this->batchA, 1, 1000);\n        $this->actingAs($this->admin);\n        $this->put($this->url('sales.items.update', $otherLine), ['revision' => 0, 'quantity' => 2])->assertNotFound();\n        $this->delete($this->url('sales.items.destroy', $otherLine), ['revision' => 0])->assertNotFound();\n        $this->assertDatabaseHas('sales', ['id' => $this->sale->id, 'revision' => 0, 'total' => 8500]);\n        $this->stock(6, 5);\n    }\n\n    public function test_stale_form_is_rejected_after_previous_item_edit(): void\n    {\n        $this->actingAs($this->admin);\n        $this->put($this->url('sales.items.update', $this->lineA), ['revision' => 0, 'quantity' => 2])\n            ->assertRedirect(route('sales.show', $this->sale));\n        $this->delete($this->url('sales.items.destroy', $this->lineB), ['revision' => 0])->assertStatus(409);\n        $this->stock(8, 5);\n        $this->assertDatabaseHas('sales', ['id' => $this->sale->id, 'revision' => 1, 'total' => 6500]);\n    }\n}\n"

import argparse
import datetime
import shutil
import sys
import tempfile
from pathlib import Path

parser = argparse.ArgumentParser(description="Tambah edit/hapus per item pada detail penjualan")
parser.add_argument("--check", action="store_true", help="Periksa kompatibilitas; tidak mengubah apa pun")
args = parser.parse_args()
root = Path.cwd()
changes = {}

def read(name):
    path = root / name
    if not path.is_file():
        raise ValueError(f"File tidak ditemukan: {name}")
    return path.read_text(encoding="utf-8")

def once(s, old, new, name):
    if s.count(old) != 1:
        raise ValueError(f"Pola tidak cocok/tidak unik: {name}: {old[:90]!r}")
    return s.replace(old, new, 1)

def prepare():
    if not (root / "artisan").is_file():
        raise ValueError("Jalankan dari root project Laravel.")
    if "SoftDeletes" not in read("app/Models/Sale.php"):
        raise ValueError("Patch sebelumnya (edit/hapus transaksi) belum terpasang.")
    if not (root / "database/migrations/2026_12_17_090000_add_sale_correction_columns.php").is_file():
        raise ValueError("Migrasi koreksi penjualan sebelumnya tidak ditemukan.")

    name = "app/Http/Controllers/SaleAdminController.php"
    s = read(name)
    if "function updateItem(" in s or "function destroyItem(" in s:
        raise ValueError("Fitur per item sudah ada. Patch dihentikan agar tidak duplikat.")
    for marker in (
        "private function claim(Sale $sale, int $revision): Sale",
        "private function assertEditable(Sale $sale): void",
        "private function assertConsistentDetails(Sale $sale): void",
        "private function restoreStock(",
        "private function cents(",
    ):
        if marker not in s:
            raise ValueError(f"Helper controller tidak ditemukan: {marker}")
    s = once(s, "use App\\Models\\Sale;",
             "use App\\Models\\Sale;\nuse App\\Models\\SaleDetail;", name)
    anchor = "    private function authorizeAdmin(): void"
    s = once(s, anchor, METHODS.rstrip() + "\n\n" + anchor, name)

    # Optional argument affects only the per-row edit; old whole-sale edit stays unchanged.
    old_sig = "    private function allocateExtra(Sale $sale, int $medicineId, int $quantity, $now): void"
    new_sig = "    private function allocateExtra(Sale $sale, int $medicineId, int $quantity, $now, ?SaleDetail $targetLine = null): void"
    s = once(s, old_sig, new_sig, name)
    old_allocation = """            // Existing detail prices stay unchanged; extra units use the batch's price.
            $sale->details()->create([
                'medicine_id' => $medicineId,
                'medicine_batch_id' => $batch->id,
                'quantity' => $take,
                'unit_price' => $batch->selling_price,
                'cost_price' => $batch->purchase_price,
                'discount' => 0,
                'line_total' => $this->cents($batch->selling_price) * $take / 100,
            ]);

            $this->movement($sale, $medicineId, (int) $batch->id, 'out', $take, $now, 'Edit: tambahan');"""
    new_allocation = """            // Merge only into the selected row when batch and historical prices match.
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
            $this->movement($sale, $medicineId, (int) $batch->id, 'out', $take, $now, $action);"""
    s = once(s, old_allocation, new_allocation, name)
    changes[name] = s

    name = "routes/web.php"
    s = read(name)
    if any(route in s for route in ("sales.items.update", "sales.items.destroy")):
        raise ValueError("Route per item sudah ada.")
    anchor = "            ->name('sales.destroy');"
    admin = s.find("Route::middleware('role:admin')->group")
    cashier = s.find("Route::middleware('role:admin,kasir')->group")
    position = s.find(anchor)
    if not (0 <= admin < position < cashier):
        raise ValueError("Route sales.destroy tidak ditemukan dalam grup admin.")
    s = once(s, anchor, anchor + """

        // Koreksi per baris detail penjualan (khusus admin).
        Route::put('/sales/{sale}/items/{detail}', [SaleAdminController::class, 'updateItem'])
            ->whereNumber('detail')->name('sales.items.update');
        Route::delete('/sales/{sale}/items/{detail}', [SaleAdminController::class, 'destroyItem'])
            ->whereNumber('detail')->name('sales.items.destroy');""", name)
    changes[name] = s

    name = "resources/views/sales/show.blade.php"
    s = read(name)
    if "data-item-edit" in s or "sales.items.update" in s:
        raise ValueError("Tampilan per item sudah ada.")
    s = once(s, "    $labaKotor = $sale->total - $totalModal;",
             """    $labaKotor = $sale->total - $totalModal;

    $isAdmin = auth()->user()->role === 'admin';
    $canEditItems = $isAdmin
        && in_array($sale->status, ['selesai', 'completed'], true)
        && (float) $sale->discount == 0
        && (float) ($sale->paid_amount ?? 0) == 0
        && (float) ($sale->change_amount ?? 0) == 0
        && $sale->details->isNotEmpty()
        && $sale->details->every(fn ($detail) =>
            $detail->medicine_batch_id && (int) $detail->quantity > 0 && (float) $detail->discount == 0
        );""", name)
    success = """    @if(session('success'))
        <div class="alert alert-success">
            {{ session('success') }}
        </div>
    @endif"""
    s = once(s, success, success + """

    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if($canEditItems)
        <div class="alert alert-info small">
            Edit jumlah per item atau hapus baris yang dipilih.
            Penambahan mengikuti FEFO tanggal penjualan asli. Batch atau harga berbeda akan menjadi baris baru.
        </div>
    @elseif($isAdmin)
        <div class="alert alert-warning small">
            Koreksi per item tidak tersedia untuk transaksi tidak aktif, data batch tidak lengkap,
            atau transaksi lama dengan diskon/pembayaran.
        </div>
    @endif""", name)
    s = once(s, "                            <th>Subtotal</th>",
             """                            <th>Subtotal</th>
                            @if($canEditItems)
                                <th>Aksi</th>
                            @endif""", name)
    subtotal = """                                <td>
                                    Rp {{ number_format($detail->line_total, 2, ',', '.') }}
                                </td>"""
    s = once(s, subtotal, subtotal + "\n" + ACTIONS.rstrip(), name)
    changes[name] = s

    name = "tests/Feature/SaleItemCorrectionTest.php"
    if (root / name).exists():
        raise ValueError(f"Tes sudah ada: {name}")
    changes[name] = TESTS

try:
    prepare()
    print("File yang disiapkan:")
    for name in changes:
        print("  " + name)
    if args.check:
        print("Cek kompatibilitas berhasil. Belum ada file atau database diubah.")
        sys.exit(0)

    backup = Path.home() / "apotek-backups" / ("sale-item-code-" + datetime.datetime.now().strftime("%Y%m%d-%H%M%S-%f"))
    backup.mkdir(parents=True)
    originals = [name for name in changes if (root / name).exists()]
    for name in originals:
        dest = backup / name
        dest.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(root / name, dest)

    written = []
    temporary = None
    try:
        for name, content in changes.items():
            path = root / name
            path.parent.mkdir(parents=True, exist_ok=True)
            with tempfile.NamedTemporaryFile(mode="w", encoding="utf-8", dir=path.parent, delete=False) as tmp:
                temporary = Path(tmp.name)
                tmp.write(content)
            temporary.chmod(path.stat().st_mode & 0o777 if path.exists() else 0o644)
            temporary.replace(path)
            temporary = None
            written.append(name)
    except Exception:
        if temporary is not None:
            temporary.unlink(missing_ok=True)
        for name in reversed(written):
            if name in originals:
                shutil.copy2(backup / name, root / name)
            else:
                (root / name).unlink(missing_ok=True)
        raise

    print("Patch berhasil. Backup kode asli:", backup)
    print("Database tidak diubah. Tidak diperlukan migrasi baru; pastikan migrasi koreksi sebelumnya sudah Ran.")
except (ValueError, OSError) as exc:
    print("Patch dihentikan:", exc, file=sys.stderr)
    sys.exit(1)
