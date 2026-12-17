#!/usr/bin/env python3
# Patch kode; tidak mengakses atau memodifikasi database.
# Jalankan dari root Laravel. Gunakan --check dahulu.

ADMIN_CONTROLLER = "<?php\n\nnamespace App\\Http\\Controllers;\n\nuse App\\Models\\Medicine;\nuse App\\Models\\MedicineBatch;\nuse App\\Models\\Sale;\nuse App\\Models\\StockMovement;\nuse Illuminate\\Http\\Request;\nuse Illuminate\\Support\\Facades\\DB;\nuse Illuminate\\Validation\\ValidationException;\n\nclass SaleAdminController extends Controller\n{\n    public function edit(Sale $sale)\n    {\n        $this->authorizeAdmin();\n        $this->assertEditable($sale);\n\n        $sale->load('details');\n        $soldDate = $sale->sold_at->toDateString();\n        $quantities = $sale->details->groupBy('medicine_id')\n            ->map(fn ($lines) => (int) $lines->sum('quantity'));\n\n        $medicines = Medicine::query()\n            ->where(function ($query) use ($quantities) {\n                $query->where('is_active', true)\n                    ->orWhereIn('id', $quantities->keys()->all());\n            })\n            ->withSum([\n                'batches as available_stock' => function ($query) use ($soldDate) {\n                    $query->where('remaining_quantity', '>', 0)\n                        ->whereDate('received_date', '<=', $soldDate)\n                        ->whereDate('expiry_date', '>=', $soldDate);\n                },\n            ], 'remaining_quantity')\n            ->orderBy('name')\n            ->get()\n            ->map(function ($medicine) use ($quantities) {\n                $existing = (int) $quantities->get($medicine->id, 0);\n                $extra = $medicine->is_active ? (int) $medicine->available_stock : 0;\n                $medicine->available_stock = $existing + $extra;\n                return $medicine;\n            })\n            ->filter(fn ($medicine) => $medicine->available_stock > 0)\n            ->values();\n\n        $initialItems = $quantities->map(\n            fn ($quantity, $medicineId) => [\n                'medicine_id' => $medicineId,\n                'quantity' => $quantity,\n            ]\n        )->values()->all();\n\n        return view('sales.create', compact('sale', 'medicines', 'initialItems'));\n    }\n\n    public function update(Request $request, Sale $sale)\n    {\n        $this->authorizeAdmin();\n\n        $data = $request->validate([\n            'revision' => 'required|integer|min:0',\n            'items' => 'required|array|min:1|max:100',\n            'items.*.medicine_id' => 'required|integer|distinct|exists:medicines,id',\n            'items.*.quantity' => 'required|integer|min:1|max:100000',\n            'notes' => 'nullable|string|max:1000',\n        ]);\n\n        DB::transaction(function () use ($sale, $data) {\n            $current = $this->claim($sale, (int) $data['revision']);\n            $current->load('details');\n            $this->assertEditable($current);\n            $this->assertConsistentDetails($current);\n\n            $desired = collect($data['items'])->mapWithKeys(\n                fn ($item) => [(int) $item['medicine_id'] => (int) $item['quantity']]\n            );\n            $existing = $current->details->groupBy('medicine_id');\n            $now = now();\n\n            // Release only quantities no longer sold, to the exact original batch.\n            // Latest detail allocations are reversed first.\n            foreach ($existing as $medicineId => $lines) {\n                $reduction = (int) $lines->sum('quantity') - (int) $desired->get($medicineId, 0);\n                foreach ($lines->sortByDesc('id') as $line) {\n                    if ($reduction <= 0) {\n                        break;\n                    }\n\n                    $giveBack = min($reduction, (int) $line->quantity);\n                    $this->restoreStock($current, $line, $giveBack, $now, 'Edit: pengembalian');\n\n                    $left = (int) $line->quantity - $giveBack;\n                    if ($left === 0) {\n                        $line->delete();\n                    } else {\n                        $line->update([\n                            'quantity' => $left,\n                            'line_total' => $this->cents($line->unit_price) * $left / 100,\n                        ]);\n                    }\n                    $reduction -= $giveBack;\n                }\n            }\n\n            // Additional quantities use FEFO and the currently available balance.\n            // The batch must have been valid on the original sale date.\n            foreach ($desired as $medicineId => $quantity) {\n                // The reduction loop may have mutated Eloquent detail objects.\n                // Read the current persisted quantity instead.\n                $persistedQuantity = (int) $current->details()\n                    ->where('medicine_id', $medicineId)->sum('quantity');\n                $needed = $quantity - $persistedQuantity;\n                if ($needed > 0) {\n                    $this->allocateExtra($current, $medicineId, $needed, $now);\n                }\n            }\n\n            $subtotal = $current->details()->get()->sum(\n                fn ($line) => $this->cents($line->line_total)\n            );\n\n            $current->update([\n                'subtotal' => $subtotal / 100,\n                'total' => $subtotal / 100,\n                'notes' => $data['notes'] ?? null,\n            ]);\n            $current->forceFill(['last_edited_by' => auth()->id()])->save();\n        }, 3);\n\n        return redirect()->route('sales.index')\n            ->with('success', 'Transaksi berhasil diubah. Stok obat telah disesuaikan.');\n    }\n\n    public function destroy(Request $request, Sale $sale)\n    {\n        $this->authorizeAdmin();\n        $data = $request->validate(['revision' => 'required|integer|min:0']);\n\n        DB::transaction(function () use ($sale, $data) {\n            $current = $this->claim($sale, (int) $data['revision']);\n            $current->load('details');\n            $this->assertConsistentDetails($current);\n            $now = now();\n\n            foreach ($current->details as $line) {\n                $this->restoreStock($current, $line, (int) $line->quantity, $now, 'Hapus: pengembalian');\n            }\n\n            // Soft delete: retain invoice and its original details for audit.\n            $current->forceFill(['deleted_by' => auth()->id()])->save();\n            $current->delete();\n        }, 3);\n\n        return redirect()->route('sales.index')\n            ->with('success', 'Transaksi berhasil dihapus. Stok telah dikembalikan ke batch asal.');\n    }\n\n    private function authorizeAdmin(): void\n    {\n        abort_unless(auth()->user()?->role === 'admin', 403);\n    }\n\n    private function claim(Sale $sale, int $revision): Sale\n    {\n        // First transaction statement is a guarded write (important for SQLite).\n        // Concurrent, repeated, or stale requests cannot restore the same stock twice.\n        $updated = Sale::query()\n            ->whereKey($sale->id)\n            ->where('revision', $revision)\n            ->whereIn('status', ['selesai', 'completed'])\n            ->increment('revision');\n\n        abort_unless($updated === 1, 409, 'Transaksi telah berubah atau tidak aktif. Buka ulang daftar transaksi.');\n\n        return Sale::query()->lockForUpdate()->findOrFail($sale->id);\n    }\n\n    private function assertEditable(Sale $sale): void\n    {\n        abort_unless(in_array($sale->status, ['selesai', 'completed'], true), 409, 'Transaksi tidak aktif.');\n\n        // The current pharmacy workflow has no discount or payment module.\n        // Do not silently change a legacy transaction's discount/payment data.\n        if ($this->cents($sale->discount) !== 0\n            || $this->cents($sale->paid_amount ?? 0) !== 0\n            || $this->cents($sale->change_amount ?? 0) !== 0\n            || $sale->details()->where('discount', '!=', 0)->exists()) {\n            throw ValidationException::withMessages([\n                'items' => 'Transaksi lama dengan diskon atau pembayaran tidak dapat diedit otomatis.',\n            ]);\n        }\n    }\n\n    private function assertConsistentDetails(Sale $sale): void\n    {\n        if ($sale->details->isEmpty() || $sale->details->contains(\n            fn ($line) => !$line->medicine_batch_id || (int) $line->quantity <= 0\n        )) {\n            throw ValidationException::withMessages([\n                'items' => 'Detail batch transaksi tidak lengkap. Stok tidak diubah.',\n            ]);\n        }\n    }\n\n    private function restoreStock(Sale $sale, $line, int $quantity, $now, string $action): void\n    {\n        // Do not restore to a random batch, or inflate above the received quantity.\n        $updated = MedicineBatch::query()\n            ->whereKey($line->medicine_batch_id)\n            ->where('medicine_id', $line->medicine_id)\n            ->whereRaw('remaining_quantity + ? <= initial_quantity', [$quantity])\n            ->increment('remaining_quantity', $quantity);\n\n        if ($updated !== 1) {\n            throw ValidationException::withMessages([\n                'items' => 'Batch asal tidak ditemukan atau saldo stok tidak konsisten. Perubahan dibatalkan.',\n            ]);\n        }\n\n        $this->movement($sale, (int) $line->medicine_id, (int) $line->medicine_batch_id,\n            'in', $quantity, $now, $action);\n    }\n\n    private function allocateExtra(Sale $sale, int $medicineId, int $quantity, $now): void\n    {\n        $medicine = Medicine::query()->whereKey($medicineId)->where('is_active', true)->first();\n        if (!$medicine) {\n            throw ValidationException::withMessages(['items' => 'Obat tambahan tidak aktif atau tidak tersedia.']);\n        }\n\n        $soldDate = $sale->sold_at->toDateString();\n        $batches = MedicineBatch::query()\n            ->where('medicine_id', $medicineId)\n            ->where('remaining_quantity', '>', 0)\n            ->whereDate('received_date', '<=', $soldDate)\n            ->whereDate('expiry_date', '>=', $soldDate)\n            ->orderBy('expiry_date')->orderBy('id')\n            ->lockForUpdate()->get();\n\n        if ((int) $batches->sum('remaining_quantity') < $quantity) {\n            throw ValidationException::withMessages([\n                'items' => 'Stok yang memenuhi tanggal penjualan tidak cukup untuk ' . $medicine->name . '.',\n            ]);\n        }\n\n        foreach ($batches as $batch) {\n            if ($quantity <= 0) {\n                break;\n            }\n            $take = min($quantity, (int) $batch->remaining_quantity);\n            $updated = MedicineBatch::query()->whereKey($batch->id)\n                ->where('remaining_quantity', '>=', $take)\n                ->decrement('remaining_quantity', $take);\n\n            if ($updated !== 1) {\n                throw ValidationException::withMessages(['items' => 'Stok berubah. Silakan ulangi transaksi.']);\n            }\n\n            // Existing detail prices stay unchanged; extra units use the batch's price.\n            $sale->details()->create([\n                'medicine_id' => $medicineId,\n                'medicine_batch_id' => $batch->id,\n                'quantity' => $take,\n                'unit_price' => $batch->selling_price,\n                'cost_price' => $batch->purchase_price,\n                'discount' => 0,\n                'line_total' => $this->cents($batch->selling_price) * $take / 100,\n            ]);\n\n            $this->movement($sale, $medicineId, (int) $batch->id, 'out', $take, $now, 'Edit: tambahan');\n            $quantity -= $take;\n        }\n        if ($quantity !== 0) {\n            throw ValidationException::withMessages(['items' => 'Stok tidak mencukupi.']);\n        }\n    }\n\n    private function movement(Sale $sale, int $medicineId, int $batchId, string $type, int $quantity, $now, string $action): void\n    {\n        StockMovement::create([\n            'medicine_id' => $medicineId,\n            'medicine_batch_id' => $batchId,\n            'user_id' => auth()->id(),\n            'movement_type' => $type,\n            'quantity' => $quantity,\n            'reference_type' => 'sale',\n            'reference_id' => $sale->id,\n            'notes' => $action . ' penjualan ' . $sale->invoice_number,\n            'moved_at' => $now,\n        ]);\n    }\n\n    private function cents($amount): int\n    {\n        return (int) round((float) $amount * 100);\n    }\n}\n"

MIGRATION = "<?php\n\nuse Illuminate\\Database\\Migrations\\Migration;\nuse Illuminate\\Database\\Schema\\Blueprint;\nuse Illuminate\\Support\\Facades\\Schema;\n\nreturn new class extends Migration\n{\n    public function up(): void\n    {\n        Schema::table('sales', function (Blueprint $table) {\n            $table->softDeletes();\n            $table->unsignedBigInteger('revision')->default(0);\n            $table->unsignedBigInteger('last_edited_by')->nullable();\n            $table->unsignedBigInteger('deleted_by')->nullable();\n        });\n    }\n\n    public function down(): void\n    {\n        // Do not resurrect deleted sales after their stock has been returned.\n        if (\\Illuminate\\Support\\Facades\\DB::table('sales')->where('revision', '>', 0)->orWhereNotNull('deleted_at')->exists()) {\n            throw new \\RuntimeException('Rollback ditolak: ada penjualan yang telah dikoreksi atau dihapus. Pulihkan backup sebelum migrasi jika diperlukan.');\n        }\n\n        Schema::table('sales', function (Blueprint $table) {\n            $table->dropColumn(['deleted_at', 'revision', 'last_edited_by', 'deleted_by']);\n        });\n    }\n};\n"

TESTS = '<?php\n\nnamespace Tests\\Feature;\n\nuse App\\Models\\Sale;\nuse App\\Models\\User;\nuse Illuminate\\Foundation\\Testing\\RefreshDatabase;\nuse Illuminate\\Support\\Facades\\DB;\nuse Tests\\TestCase;\n\nclass SaleAdminCorrectionTest extends TestCase\n{\n    use RefreshDatabase;\n\n    private User $admin;\n    private User $cashier;\n    private Sale $sale;\n    private int $medicineId;\n    private int $otherMedicineId;\n    private int $batchId;\n    private int $otherBatchId;\n\n    protected function setUp(): void\n    {\n        parent::setUp();\n\n        $this->admin = User::factory()->create([\'role\' => \'admin\']);\n        $this->cashier = User::factory()->create([\'role\' => \'kasir\']);\n\n        $category = DB::table(\'categories\')->insertGetId([\n            \'name\' => \'Kategori tes koreksi\',\n        ]);\n\n        $this->medicineId = $this->makeMedicine($category, \'TES-A\');\n        $this->otherMedicineId = $this->makeMedicine($category, \'TES-B\');\n        $this->batchId = $this->makeBatch($this->medicineId, 10, 7, 1500);\n        $this->otherBatchId = $this->makeBatch($this->otherMedicineId, 5, 5, 2000);\n\n        $this->sale = Sale::create([\n            \'invoice_number\' => \'INV-TEST-EDIT\', \'user_id\' => $this->cashier->id,\n            \'subtotal\' => 3000, \'discount\' => 0, \'total\' => 3000,\n            \'status\' => \'selesai\', \'sold_at\' => now()->subDay(),\n        ]);\n        $this->sale->details()->create([\n            \'medicine_id\' => $this->medicineId, \'medicine_batch_id\' => $this->batchId,\n            \'quantity\' => 3, \'unit_price\' => 1000, \'cost_price\' => 500,\n            \'discount\' => 0, \'line_total\' => 3000,\n        ]);\n        $this->sale->refresh();\n    }\n\n    private function makeMedicine(int $category, string $code): int\n    {\n        return DB::table(\'medicines\')->insertGetId([\n            \'medicine_code\' => $code, \'category_id\' => $category,\n            \'name\' => \'Obat \' . $code, \'unit\' => \'pcs\',\n            \'purchase_price\' => 500, \'selling_price\' => 1500,\n            \'minimum_stock\' => 1, \'is_active\' => true,\n        ]);\n    }\n\n    private function makeBatch(int $medicine, int $initial, int $remaining, int $price, string $number = \'1\'): int\n    {\n        return DB::table(\'medicine_batches\')->insertGetId([\n            \'medicine_id\' => $medicine, \'batch_number\' => $number,\n            \'received_date\' => now()->subDays(10)->toDateString(),\n            \'expiry_date\' => now()->addDays(30)->toDateString(),\n            \'initial_quantity\' => $initial, \'remaining_quantity\' => $remaining,\n            \'purchase_price\' => 500, \'selling_price\' => $price,\n        ]);\n    }\n\n    private function form(int $revision, int $medicine, int $quantity): array\n    {\n        return [\'revision\' => $revision, \'items\' => [\n            [\'medicine_id\' => $medicine, \'quantity\' => $quantity],\n        ]];\n    }\n\n    private function stock(int $batch, int $quantity): void\n    {\n        $this->assertDatabaseHas(\'medicine_batches\', [\n            \'id\' => $batch, \'remaining_quantity\' => $quantity,\n        ]);\n    }\n\n    public function test_admin_can_edit_increase_decrease_and_delete_without_double_return(): void\n    {\n        $this->actingAs($this->admin);\n        $this->get(route(\'sales.edit\', $this->sale))->assertOk()\n            ->assertViewHas(\'initialItems\', [\n                [\'medicine_id\' => $this->medicineId, \'quantity\' => 3],\n            ]);\n\n        $this->put(route(\'sales.update\', $this->sale), $this->form(0, $this->medicineId, 5))\n            ->assertRedirect(route(\'sales.index\'));\n        $this->stock($this->batchId, 5);\n        $this->assertDatabaseHas(\'sales\', [\n            \'id\' => $this->sale->id, \'total\' => 6000, \'revision\' => 1,\n            \'user_id\' => $this->cashier->id, \'invoice_number\' => \'INV-TEST-EDIT\',\n            \'last_edited_by\' => $this->admin->id,\n        ]);\n        $this->assertDatabaseHas(\'stock_movements\', [\n            \'reference_id\' => $this->sale->id, \'medicine_batch_id\' => $this->batchId,\n            \'user_id\' => $this->admin->id, \'movement_type\' => \'out\', \'quantity\' => 2,\n        ]);\n\n        $this->put(route(\'sales.update\', $this->sale), $this->form(1, $this->medicineId, 2))\n            ->assertRedirect(route(\'sales.index\'));\n        $this->stock($this->batchId, 8);\n        $this->assertDatabaseHas(\'sales\', [\'id\' => $this->sale->id, \'total\' => 2000, \'revision\' => 2]);\n\n        $this->delete(route(\'sales.destroy\', $this->sale), [\'revision\' => 2])\n            ->assertRedirect(route(\'sales.index\'));\n        $this->stock($this->batchId, 10);\n        $this->assertSoftDeleted(\'sales\', [\'id\' => $this->sale->id, \'deleted_by\' => $this->admin->id]);\n        $this->assertDatabaseHas(\'sale_details\', [\'sale_id\' => $this->sale->id, \'quantity\' => 2]);\n        $this->assertDatabaseHas(\'stock_movements\', [\n            \'reference_id\' => $this->sale->id, \'medicine_batch_id\' => $this->batchId,\n            \'user_id\' => $this->admin->id, \'movement_type\' => \'in\', \'quantity\' => 2,\n        ]);\n        $this->delete(route(\'sales.destroy\', $this->sale), [\'revision\' => 2])->assertNotFound();\n        $this->get(route(\'sales.show\', $this->sale))->assertNotFound();\n        $this->get(route(\'sales.receipt\', $this->sale))->assertNotFound();\n        $this->stock($this->batchId, 10);\n\n        $this->get(route(\'sales.index\'))->assertOk()->assertDontSee(\'INV-TEST-EDIT\');\n        $this->assertSame(0, Sale::count());\n    }\n\n    public function test_replacing_medicine_restores_original_batch_and_consumes_new_batch(): void\n    {\n        $this->actingAs($this->admin)\n            ->put(route(\'sales.update\', $this->sale), $this->form(0, $this->otherMedicineId, 2))\n            ->assertRedirect(route(\'sales.index\'));\n        $this->stock($this->batchId, 10);\n        $this->stock($this->otherBatchId, 3);\n        $this->assertDatabaseMissing(\'sale_details\', [\'sale_id\' => $this->sale->id, \'medicine_id\' => $this->medicineId]);\n        $this->assertDatabaseHas(\'sale_details\', [\n            \'sale_id\' => $this->sale->id, \'medicine_batch_id\' => $this->otherBatchId,\n            \'quantity\' => 2, \'line_total\' => 4000,\n        ]);\n    }\n\n    public function test_insufficient_stock_rolls_back_reduction_revision_and_movements(): void\n    {\n        $this->actingAs($this->admin)\n            ->from(route(\'sales.edit\', $this->sale))\n            ->put(route(\'sales.update\', $this->sale), $this->form(0, $this->otherMedicineId, 6))\n            ->assertSessionHasErrors(\'items\');\n        $this->stock($this->batchId, 7);\n        $this->stock($this->otherBatchId, 5);\n        $this->assertDatabaseHas(\'sales\', [\'id\' => $this->sale->id, \'revision\' => 0, \'total\' => 3000]);\n        $this->assertDatabaseHas(\'sale_details\', [\'sale_id\' => $this->sale->id, \'quantity\' => 3]);\n        $this->assertDatabaseCount(\'stock_movements\', 0);\n    }\n\n    public function test_cashier_cannot_edit_or_delete_even_own_sale(): void\n    {\n        $this->actingAs($this->cashier);\n        $this->get(route(\'sales.edit\', $this->sale))->assertForbidden();\n        $this->put(route(\'sales.update\', $this->sale), $this->form(0, $this->medicineId, 4))->assertForbidden();\n        $this->delete(route(\'sales.destroy\', $this->sale), [\'revision\' => 0])->assertForbidden();\n        $this->get(route(\'sales.index\'))->assertOk()\n            ->assertDontSee(route(\'sales.edit\', $this->sale))\n            ->assertDontSee(\'data-sale-delete\', false);\n        $this->stock($this->batchId, 7);\n        $this->assertDatabaseCount(\'stock_movements\', 0);\n    }\n\n    public function test_stale_form_cannot_overwrite_newer_revision(): void\n    {\n        $this->actingAs($this->admin);\n        $this->put(route(\'sales.update\', $this->sale), $this->form(0, $this->medicineId, 4))\n            ->assertRedirect(route(\'sales.index\'));\n        $this->put(route(\'sales.update\', $this->sale), $this->form(0, $this->medicineId, 5))\n            ->assertStatus(409);\n        $this->delete(route(\'sales.destroy\', $this->sale), [\'revision\' => 0])->assertStatus(409);\n        $this->stock($this->batchId, 6);\n    }\n\n    public function test_extra_stock_uses_fefo_on_sale_date_and_not_later_receipts(): void\n    {\n        $earlierBatch = $this->makeBatch($this->medicineId, 2, 2, 1200, \'2\');\n        DB::table(\'medicine_batches\')->where(\'id\', $earlierBatch)\n            ->update([\'expiry_date\' => now()->addDays(5)->toDateString()]);\n\n        $laterReceipt = $this->makeBatch($this->medicineId, 20, 20, 900, \'3\');\n        DB::table(\'medicine_batches\')->where(\'id\', $laterReceipt)->update([\n            \'received_date\' => now()->toDateString(),\n            \'expiry_date\' => now()->addDays(2)->toDateString(),\n        ]);\n\n        $this->actingAs($this->admin)\n            ->put(route(\'sales.update\', $this->sale), $this->form(0, $this->medicineId, 6))\n            ->assertRedirect(route(\'sales.index\'));\n        $this->stock($earlierBatch, 0);\n        $this->stock($this->batchId, 6);\n        $this->stock($laterReceipt, 20);\n    }\n\n    public function test_missing_batch_blocks_delete_without_stock_changes(): void\n    {\n        $this->sale->details()->update([\'medicine_batch_id\' => null]);\n        $this->actingAs($this->admin)\n            ->from(route(\'sales.index\'))\n            ->delete(route(\'sales.destroy\', $this->sale), [\'revision\' => 0])\n            ->assertSessionHasErrors(\'items\');\n        $this->stock($this->batchId, 7);\n        $this->assertDatabaseHas(\'sales\', [\'id\' => $this->sale->id, \'deleted_at\' => null, \'revision\' => 0]);\n        $this->assertDatabaseCount(\'stock_movements\', 0);\n    }\n\n    public function test_cashier_list_ignores_another_user_filter(): void\n    {\n        $other = Sale::create([\n            \'invoice_number\' => \'INV-OTHER\', \'user_id\' => $this->admin->id, \'status\' => \'selesai\',\n            \'sold_at\' => now(), \'total\' => 1, \'subtotal\' => 1,\n        ]);\n        $this->actingAs($this->cashier)\n            ->get(route(\'sales.index\', [\'user_id\' => $this->admin->id]))\n            ->assertOk()->assertSee($this->sale->invoice_number)\n            ->assertDontSee($other->invoice_number)->assertDontSee(\'name="user_id"\', false);\n        $this->get(route(\'sales.show\', $other))->assertForbidden();\n        $this->get(route(\'sales.receipt\', $other))->assertForbidden();\n    }\n}\n'

INDEX_METHOD = "    public function index(Request $request)\n    {\n        $isAdmin = auth()->user()->role === 'admin';\n        $rules = [\n            'start_date' => 'nullable|date_format:Y-m-d',\n            'end_date' => 'nullable|date_format:Y-m-d',\n        ];\n\n        if ($isAdmin) {\n            $rules['user_id'] = 'nullable|integer|exists:users,id';\n        }\n        if ($request->filled('start_date')) {\n            $rules['end_date'] .= '|after_or_equal:start_date';\n        }\n\n        $data = $request->validate($rules);\n        $startDate = $data['start_date'] ?? null;\n        $endDate = $data['end_date'] ?? null;\n        $userId = $isAdmin ? ($data['user_id'] ?? null) : auth()->id();\n\n        $users = $isAdmin\n            ? \\App\\Models\\User::whereIn('id', Sale::select('user_id'))\n                ->orderBy('name')->get(['id', 'name'])\n            : collect();\n\n        $sales = Sale::with('user')\n            ->when($startDate, fn ($query) => $query->whereDate('sold_at', '>=', $startDate))\n            ->when($endDate, fn ($query) => $query->whereDate('sold_at', '<=', $endDate))\n            ->when($userId !== null, fn ($query) => $query->where('user_id', $userId))\n            ->orderByDesc('sold_at')\n            ->orderByDesc('id')\n            ->paginate(20)\n            ->appends(array_filter([\n                'start_date' => $startDate,\n                'end_date' => $endDate,\n                'user_id' => $isAdmin ? $userId : null,\n            ], fn ($value) => $value !== null));\n\n        return view('sales.index', compact('sales', 'users', 'startDate', 'endDate', 'userId'));\n    }\n\n"

import argparse
import datetime
import re
import shutil
import sys
import tempfile
from pathlib import Path

parser = argparse.ArgumentParser(description="Patch edit & hapus penjualan khusus admin - Apotek Intan Farma")
parser.add_argument("--check", action="store_true", help="Periksa kompatibilitas tanpa mengubah file")
args = parser.parse_args()
root = Path.cwd()
changes = {}

def read(name):
    path = root / name
    if not path.is_file():
        raise ValueError(f"File tidak ditemukan: {name}")
    return path.read_text(encoding="utf-8")

def replace_once(s, old, new, name):
    if s.count(old) != 1:
        raise ValueError(f"Pola tidak cocok atau tidak unik di {name}: {old[:90]!r}")
    return s.replace(old, new, 1)

def save(name, content):
    if name in changes:
        raise ValueError(f"Duplikat file: {name}")
    changes[name] = content

def add(name, content):
    if (root / name).exists():
        raise ValueError(f"File baru sudah ada; patch tidak menimpa: {name}")
    save(name, content)

def prepare():
    if not (root / "artisan").is_file():
        raise ValueError("Jalankan dari root project Laravel (/workspaces/apotek-intan-farma).")

    name = "app/Models/Sale.php"
    s = read(name)
    if "SoftDeletes" in s:
        raise ValueError("Model Sale sudah menggunakan SoftDeletes. Periksa migrasi sebelum menjalankan patch.")
    s = replace_once(s, "use Illuminate\\Database\\Eloquent\\Model;",
        "use Illuminate\\Database\\Eloquent\\Model;\nuse Illuminate\\Database\\Eloquent\\SoftDeletes;", name)
    s = replace_once(s, "class Sale extends Model\n{", "class Sale extends Model\n{\n    use SoftDeletes;\n", name)
    save(name, s)

    name = "routes/web.php"
    s = read(name)
    if any(key in s for key in ("sales.edit", "sales.update", "sales.destroy")):
        raise ValueError("Route edit/update/destroy penjualan sudah ada.")
    s = replace_once(s, "use App\\Http\\Controllers\\SaleController;",
        "use App\\Http\\Controllers\\SaleController;\nuse App\\Http\\Controllers\\SaleAdminController;", name)
    anchor = "Route::middleware('role:admin')->group(function () {"
    s = replace_once(s, anchor, anchor + """

        // Koreksi penjualan hanya untuk admin.
        Route::get('/sales/{sale}/edit', [SaleAdminController::class, 'edit'])
            ->name('sales.edit');
        Route::put('/sales/{sale}', [SaleAdminController::class, 'update'])
            ->name('sales.update');
        Route::delete('/sales/{sale}', [SaleAdminController::class, 'destroy'])
            ->name('sales.destroy');
""", name)
    save(name, s)

    name = "app/Http/Controllers/SaleController.php"
    s = read(name)
    match = re.search(r"(?m)^    public function index\(Request \$request\)\s*\{.*?^    \}\n", s, re.S)
    if not match or "paginate(20)" not in match.group() or "start_date" not in match.group():
        raise ValueError(f"Method index berbeda dari kode yang diterima: {name}")
    s = s[:match.start()] + INDEX_METHOD.rstrip() + "\n" + s[match.end():]
    for signature in ("public function show(Sale $sale)", "public function receipt(Sale $sale, string $paper = '80')"):
        method = re.search(r"(?ms)^    " + re.escape(signature) + r"\s*\{(.*?)^    \}", s)
        if not method:
            raise ValueError(f"Method tidak cocok: {signature}")
        body = method.group(1)
        if "auth()->id()" in body and "user_id" in body and ("abort_if" in body or "abort_unless" in body):
            continue
        guard = """
        abort_unless(
            auth()->user()->role === 'admin' || (int) $sale->user_id === (int) auth()->id(),
            403,
            'Anda tidak memiliki akses ke transaksi ini.'
        );
"""
        prefix = "    " + signature + "\n    {"
        s = replace_once(s, prefix, prefix + guard, name)
    save(name, s)

    name = "resources/views/sales/index.blade.php"
    s = read(name)
    # Hide the entire officer select (not merely its options) for cashiers.
    m = re.search(r'(?ms)^                <div class="col-md-3">\s*<label class="form-label">\s*Petugas\s*</label>.*?</select>\s*</div>', s)
    if not m:
        raise ValueError("Blok filter Petugas pada sales/index.blade.php tidak ditemukan.")
    division = m.group()
    before = s[:m.start()]
    if not re.search(r"@if\s*\(auth\(\)->user\(\)->role === 'admin'\)\s*$", before):
        division = division.replace("                        @if (auth()->user()->role === 'admin')\n", "", 1)
        if "@if" not in division:
            division = division.replace("                        @endif\n", "", 1)
        s = s[:m.start()] + "                @if (auth()->user()->role === 'admin')\n" + division + "\n                @endif" + s[m.end():]

    detail_link = """                                    <a href="{{ route('sales.show', $sale) }}"
                                       class="btn btn-sm btn-outline-primary">
                                        <i class="bi bi-eye"></i> Detail
                                    </a>"""
    actions = detail_link + """
                                    @if(auth()->user()->role === 'admin' && in_array($sale->status, ['selesai', 'completed'], true))
                                        <a href="{{ route('sales.edit', $sale) }}"
                                           class="btn btn-sm btn-outline-warning">
                                            <i class="bi bi-pencil-square"></i> Edit
                                        </a>
                                        <form method="POST"
                                              action="{{ route('sales.destroy', $sale) }}"
                                              class="d-inline" data-sale-delete
                                              onsubmit="return confirm('Hapus transaksi ini? Stok akan dikembalikan ke batch asal.');">
                                            @csrf
                                            @method('DELETE')
                                            <input type="hidden" name="revision" value="{{ $sale->revision }}">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">
                                                <i class="bi bi-trash"></i> Hapus
                                            </button>
                                        </form>
                                    @endif"""
    s = replace_once(s, detail_link, actions, name)
    save(name, s)

    name = "resources/views/sales/create.blade.php"
    s = read(name)
    for old, new in [
        ("@section('content')", "@section('content')\n\n@php($isEditing = isset($sale))"),
        ('<h4 class="fw-bold mb-1">Transaksi Baru</h4>', '<h4 class="fw-bold mb-1">{{ $isEditing ? "Edit Transaksi" : "Transaksi Baru" }}</h4>'),
        ('Penjualan obat menggunakan metode FEFO', '{{ $isEditing ? $sale->invoice_number . " | Koreksi jumlah berdasarkan batch" : "Penjualan obat menggunakan metode FEFO" }}'),
        ('<form action="{{ route(\'sales.store\') }}" method="POST" id="saleForm">\n        @csrf',
         '<form action="{{ $isEditing ? route(\'sales.update\', $sale) : route(\'sales.store\') }}" method="POST" id="saleForm">\n        @csrf\n        @if($isEditing)\n            @method(\'PUT\')\n            <input type="hidden" name="revision" value="{{ old(\'revision\', $sale->revision) }}">\n        @endif'),
        ('<th>Stok Tersedia</th>', '<th>{{ $isEditing ? "Maks. jumlah koreksi" : "Stok Tersedia" }}</th>'),
        ("{{ old('notes') }}", "{{ old('notes', $isEditing ? $sale->notes : null) }}"),
        ("Harga dan total penjualan dihitung oleh sistem\n                            berdasarkan batch FEFO yang digunakan.", """@if($isEditing)
                                Jumlah lama sudah termasuk dalam batas koreksi.
                                Pengurangan dikembalikan ke batch asal; tambahan memakai FEFO yang valid pada tanggal penjualan.
                                Harga jumlah lama tidak berubah. Tambahan memakai harga batch saat ini.
                            @else
                                Harga dan total penjualan dihitung oleh sistem berdasarkan batch FEFO yang digunakan.
                            @endif"""),
        ('                            Simpan Penjualan', '                            {{ $isEditing ? "Simpan Perubahan" : "Simpan Penjualan" }}'),
        ("const previousItems = @json(old('items', []));", "const previousItems = @json(old('items', $initialItems ?? []));"),
        ("if (!confirm('Simpan transaksi dan kurangi stok obat?')) {",
         "if (!confirm(@json($isEditing ? 'Simpan perubahan dan sesuaikan stok obat?' : 'Simpan transaksi dan kurangi stok obat?'))) {"),
    ]:
        s = replace_once(s, old, new, name)
    # Do not silently lower submitted quantities on a validation error.
    old_qty = """quantity: Math.max(
                    1,
                    Math.min(
                        Number(item.quantity) || 1,
                        product.stock,
                        100000
                    )
                )"""
    s = replace_once(s, old_qty, "quantity: Number(item.quantity) || 1", name)
    save(name, s)

    name = "app/Http/Controllers/ReportController.php"
    s = read(name)
    if "Sale::where('status', 'completed')" in s:
        s = replace_once(s, "Sale::where('status', 'completed')",
            "Sale::whereIn('status', ['selesai', 'completed'])", name)
        save(name, s)
    else:
        print("Catatan: status laporan berbeda; periksa ReportController secara manual.")

    add("app/Http/Controllers/SaleAdminController.php", ADMIN_CONTROLLER)
    add("database/migrations/2026_12_17_090000_add_sale_correction_columns.php", MIGRATION)
    add("tests/Feature/SaleAdminCorrectionTest.php", TESTS)

def audit_raw_queries():
    for path in (root / "app").rglob("*.php"):
        if path.name in ("SaleAdminController.php", "SaleController.php"):
            continue
        text = path.read_text(encoding="utf-8", errors="replace")
        patterns = [
            r"DB::table\(\s*['\"]sales\b",
            r"DB::table\(\s*['\"]sale_details\b",
            r"(?:join|leftJoin|rightJoin)\(\s*['\"](?:sales|sale_details)\b",
            r"SaleDetail::(?:query|where|with|sum|select|all|count)",
            r"\bFROM\s+(?:sales|sale_details)\b",
        ]
        if any(re.search(p, text, flags=re.I) for p in patterns):
            print("PERHATIAN: periksa query mentah/relasi detail agar transaksi soft-delete tidak ikut dihitung:", path.relative_to(root))

try:
    prepare()
    print("File yang disiapkan:")
    for name in changes:
        print("  " + name)
    audit_raw_queries()
    if args.check:
        print("Cek kompatibilitas berhasil. Belum ada file atau database diubah.")
        sys.exit(0)

    backup = Path.home() / "apotek-backups" / ("sale-admin-code-" + datetime.datetime.now().strftime("%Y%m%d-%H%M%S-%f"))
    backup.mkdir(parents=True)
    originals = [name for name in changes if (root / name).exists()]
    for name in originals:
        dest = backup / name
        dest.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(root / name, dest)

    written = []
    try:
        for name, content in changes.items():
            path = root / name
            path.parent.mkdir(parents=True, exist_ok=True)
            with tempfile.NamedTemporaryFile(mode="w", encoding="utf-8", dir=path.parent, delete=False) as tmp:
                tmp.write(content)
                temporary = Path(tmp.name)
            if path.exists():
                temporary.chmod(path.stat().st_mode & 0o777)
            else:
                temporary.chmod(0o644)
            temporary.replace(path)
            written.append(name)
    except Exception:
        for name in reversed(written):
            if name in originals:
                shutil.copy2(backup / name, root / name)
            else:
                (root / name).unlink(missing_ok=True)
        raise

    print("Patch kode berhasil. Backup file asli:", backup)
    print("Database belum diubah. Jalankan tes dengan SQLite :memory:, kemudian backup database dan jalankan php artisan migrate.")
except (ValueError, OSError) as exc:
    print("Patch dihentikan:", exc, file=sys.stderr)
    sys.exit(1)
