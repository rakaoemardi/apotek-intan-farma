<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileLayoutTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('Run with SQLite :memory: only.');
        }
    }

    public function test_mobile_navigation_respects_user_role(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $cashier = User::factory()->create(['role' => 'kasir']);

        $this->actingAs($admin)->get(route('sales.index'))
            ->assertOk()
            ->assertSee('aria-label="Navigasi cepat"', false)
            ->assertSee('data-bs-toggle="offcanvas"', false)
            ->assertSee('id="sidebar"', false)
            ->assertSee(route('batches.index'), false);

        $this->actingAs($cashier)->get(route('sales.index'))
            ->assertOk()
            ->assertSee('aria-label="Navigasi cepat"', false)
            ->assertSee(route('sales.create'), false)
            ->assertDontSee(route('batches.index'), false);
    }

    public function test_sale_form_has_mobile_cart_and_accessible_search(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'kasir']))
            ->get(route('sales.create'))
            ->assertOk()
            ->assertSee('id="mobileCartCount"', false)
            ->assertSee('href="#saleCart"', false)
            ->assertSee('class="table align-middle sale-product-table"', false)
            ->assertSee('aria-label="Cari obat"', false)
            ->assertSee('id="medicineSearchResult"', false)
            ->assertSee('href="#searchMedicine"', false)
            ->assertSee('id="submitSale"', false);
    }

    public function test_record_lists_opt_in_to_responsive_view_without_affecting_print(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]));

        foreach ([
            'categories.index', 'medicines.index', 'batches.index',
            'stock-movements.index', 'sales.index', 'reports.expiry',
        ] as $name) {
            $this->get(route($name))
                ->assertOk()
                ->assertSee('table-responsive record-view', false)
                ->assertSee(asset('css/apotek-responsive.css'), false)
                ->assertSee(asset('js/apotek-responsive.js'), false)
                ->assertSee('href="#mainContent"', false);
        }

        $this->get(route('reports.sales'))
            ->assertOk()->assertSee('id="sales-report-chart"', false)
            ->assertSee('id="gross-profit-chart"', false)
            ->assertSee('id="top-selling-medicines"', false)
            ->assertDontSee('table-responsive record-view', false)
            ->assertSee(asset('js/apotek-responsive.js'), false);

        $this->get(route('reports.sales', ['cetak' => 1]))
            ->assertOk()
            ->assertDontSee('apotek-responsive.js', false);
        $this->get(route('reports.expiry', ['cetak' => 1]))
            ->assertOk()
            ->assertDontSee('apotek-responsive.js', false);
    }
}
