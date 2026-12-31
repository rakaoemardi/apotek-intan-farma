<?php

namespace Tests\Feature;

use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class SaleReceiptTest extends TestCase
{
    use RefreshDatabase;

    // Fail before migrating if the test points to the actual pharmacy database.
    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:') {
            throw new RuntimeException(
                'Run with DB_CONNECTION=sqlite DB_DATABASE=:memory:.'
            );
        }
    }

    private function transaction(): Sale
    {
        $cashier = User::factory()->create(['role' => 'kasir']);
        $medicine = Medicine::create([
            'medicine_code' => 'MED-RECEIPT',
            'name' => 'Paramex',
            'selling_price' => 99999, // The receipt must use the stored sale price.
        ]);
        $batch = MedicineBatch::create([
            'medicine_id' => $medicine->id,
            'batch_number' => '1',
            'received_date' => '2026-12-01',
            'expiry_date' => '2027-12-01',
            'initial_quantity' => 10,
            'remaining_quantity' => 8,
            'purchase_price' => 7000,
            'selling_price' => 14000,
        ]);
        $sale = Sale::create([
            'invoice_number' => 'INV-THERMAL-001',
            'user_id' => $cashier->id,
            'sold_at' => '2026-12-14 09:30:00',
            'subtotal' => 24500,
            'discount' => 1500,
            'total' => 23000,
            'status' => 'selesai',
        ]);
        $sale->details()->create([
            'medicine_id' => $medicine->id,
            'medicine_batch_id' => $batch->id,
            'quantity' => 2,
            'unit_price' => 12500,
            'cost_price' => 7000,
            'discount' => 500,
            'line_total' => 24500,
        ]);

        return $sale;
    }

    public function test_cashier_can_open_both_paper_widths_and_default(): void
    {
        $sale = $this->transaction();
        $this->actingAs($sale->user);

        foreach (['58', '80', null] as $paper) {
            $parameters = ['sale' => $sale];
            if ($paper !== null) {
                $parameters['paper'] = $paper;
            }

            $this->get(route('sales.receipt', $parameters))
                ->assertOk()
                ->assertViewIs('sales.nota')
                ->assertViewHas('paper', $paper ?? '80')
                ->assertSee('data-paper="'.($paper ?? '80').'"', false)
                ->assertSee('Apotek Intan Farma')
                ->assertSee('INV-THERMAL-001')
                ->assertSee('14/12/2026 09:30')
                ->assertSee('Paramex')
                ->assertSee('2 × Rp 12.500')
                ->assertSee('Diskon item Rp 500')
                ->assertSee('Rp 24.500')
                ->assertSee('Rp 1.500')
                ->assertSee('Rp 23.000')
                ->assertDontSee('Rp 99.999')
                ->assertDontSee('Rp 14.000')
                ->assertDontSee('Rp 7.000')
                ->assertDontSee('Pelanggan')
                ->assertDontSee('Pembayaran')
                ->assertDontSee('Dibayar')
                ->assertSeeInOrder(['Uang diterima', '—', 'Kembalian', '—', 'Nominal tunai tidak tercatat.'])
                ->assertViewHas('sale', fn (Sale $loaded) =>
                    $loaded->relationLoaded('details')
                    && $loaded->details->first()->relationLoaded('medicine')
                    && ! $loaded->relationLoaded('customer')
                    && ! $loaded->relationLoaded('payments'));
        }
    }

    public function test_admin_can_open_receipt_from_existing_sale_detail(): void
    {
        $sale = $this->transaction();
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->get(route('sales.show', $sale))
            ->assertOk()
            ->assertSee('Cetak Nota')
            ->assertSee(route('sales.receipt', ['sale' => $sale, 'paper' => '80']));

        $this->get(route('sales.receipt', ['sale' => $sale, 'paper' => '80']))
            ->assertOk()
            ->assertDontSee('Harga Modal')
            ->assertDontSee('Laba Kotor');
    }

    public function test_legacy_print_links_redirect_to_the_new_receipt(): void
    {
        $sale = $this->transaction();
        $this->actingAs($sale->user);

        foreach (['58', '80', 'A4'] as $paper) {
            $this->get(route('sales.show', [
                'sale' => $sale, 'cetak' => 1, 'kertas' => $paper,
            ]))->assertRedirect(route('sales.receipt', [
                'sale' => $sale, 'paper' => $paper === '58' ? '58' : '80',
            ]));
        }
    }

    public function test_receipt_requires_authentication_and_allowed_role(): void
    {
        $sale = $this->transaction();
        $url = route('sales.receipt', $sale);
        $this->get($url)->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create(['role' => 'viewer']))
            ->get($url)
            ->assertForbidden();
    }

    public function test_invalid_paper_and_missing_sale_return_not_found(): void
    {
        $sale = $this->transaction();
        $this->actingAs($sale->user);

        $this->get(route('sales.receipt', ['sale' => $sale, 'paper' => 'A4']))
            ->assertNotFound();

        $this->get(route('sales.receipt', ['sale' => $sale->id + 1000, 'paper' => '58']))
            ->assertNotFound();
    }

    public function test_opening_receipt_does_not_change_sale_or_stock(): void
    {
        $sale = $this->transaction();
        $batchId = $sale->details()->firstOrFail()->medicine_batch_id;
        $this->actingAs($sale->user);

        foreach (['58', '80', '58'] as $paper) {
            $this->get(route('sales.receipt', ['sale' => $sale, 'paper' => $paper]))
                ->assertOk();
        }

        $this->assertDatabaseHas('medicine_batches', [
            'id' => $batchId, 'remaining_quantity' => 8,
        ]);
        $this->assertDatabaseHas('sale_details', [
            'sale_id' => $sale->id, 'quantity' => 2, 'line_total' => 24500,
        ]);
        $this->assertDatabaseHas('sales', ['id' => $sale->id, 'total' => 23000]);
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('sale_details', 1);
        $this->assertDatabaseCount('stock_movements', 0);
    }
    public function test_success_notification_is_displayed_once(): void
    {
        $sale = $this->transaction();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]));
        $message = 'Penjualan berhasil disimpan.';

        foreach ([
            route('sales.show', $sale),
            route('sales.index'),
            route('batches.index'),
            route('medicines.index'),
            route('categories.index'),
            route('users.index'),
        ] as $url) {
            $response = $this->withSession(['success' => $message])->get($url);
            $response->assertOk()
                ->assertSee($message)
                ->assertSee('alert alert-success alert-dismissible fade show', false);
            $this->assertSame(1, substr_count($response->getContent(), $message), $url);
        }
    }
}
