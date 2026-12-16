from pathlib import Path
from datetime import datetime
import shutil

controller = Path("app/Http/Controllers/MedicineBatchController.php")
blade = Path("resources/views/batches/index.blade.php")
test = Path("tests/Feature/MedicineBatchSortTest.php")

def replace_once(text, old, new):
    if text.count(old) != 1:
        raise SystemExit("Kode berbeda dari versi yang diperiksa. Tidak ada file diubah.")
    return text.replace(old, new, 1)

if test.exists():
    raise SystemExit("MedicineBatchSortTest.php sudah ada. Tidak ada file diubah.")

c = controller.read_text()
v = blade.read_text()

c = replace_once(c, """        $batches = MedicineBatch::with('medicine')
            ->orderBy('expiry_date')
            ->paginate(15);""", """        $sort = request()->query('sort', 'expiry');

        if (!in_array($sort, [
            'expiry', 'received_desc', 'received_asc', 'name_asc', 'name_desc',
        ], true)) {
            $sort = 'expiry';
        }

        $query = MedicineBatch::with('medicine')
            ->select('medicine_batches.*');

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
            ->appends(['sort' => $sort]);""")
c = replace_once(c, """        return view('batches.index', compact(
            'batches',""", """        return view('batches.index', compact(
            'sort',
            'batches',""")
v = replace_once(v, """            <strong>Daftar Seluruh Stok Obat</strong>""", """            <strong>Daftar Seluruh Stok Obat</strong>
            <form action="{{ route('batches.index') }}" method="GET"
                  class="d-flex flex-wrap align-items-center gap-2 mt-2">
                <label for="sort" class="form-label mb-0">Urutkan berdasarkan:</label>
                <select id="sort" name="sort" class="form-select form-select-sm w-auto">
                    <option value="expiry" @selected($sort === 'expiry')>Kedaluwarsa terdekat</option>
                    <option value="received_desc" @selected($sort === 'received_desc')>Tanggal masuk terbaru</option>
                    <option value="received_asc" @selected($sort === 'received_asc')>Tanggal masuk terlama</option>
                    <option value="name_asc" @selected($sort === 'name_asc')>Nama obat A–Z</option>
                    <option value="name_desc" @selected($sort === 'name_desc')>Nama obat Z–A</option>
                </select>
                <button class="btn btn-sm btn-primary" type="submit">Terapkan</button>
            </form>""")

test_code = r"""<?php

namespace Tests\Feature;

use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MedicineBatchSortTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('Use SQLite :memory: for this test.');
        }
    }

    public function test_stock_sorting_and_pagination_parameters(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $ids = [];
        foreach ([
            ['zeta', '2026-12-01', '2029-01-01'],
            ['Alpha', '2026-12-03', '2029-03-01'],
            ['Beta', '2026-12-02', '2029-02-01'],
        ] as $i => [$name, $received, $expiry]) {
            $medicine = Medicine::create([
                'medicine_code' => 'SORT-'.$i, 'name' => $name,
            ]);
            $ids[] = MedicineBatch::create([
                'medicine_id' => $medicine->id, 'batch_number' => '1',
                'received_date' => $received, 'expiry_date' => $expiry,
                'initial_quantity' => 10, 'remaining_quantity' => 10,
                'purchase_price' => 1000, 'selling_price' => 1500,
            ])->id;
        }
        [$a, $b, $c] = $ids;

        foreach ([
            'expiry' => [$a, $c, $b],
            'received_desc' => [$b, $c, $a],
            'received_asc' => [$a, $c, $b],
            'name_asc' => [$b, $c, $a],
            'name_desc' => [$a, $c, $b],
            'invalid' => [$a, $c, $b],
        ] as $sort => $expected) {
            $selected = $sort === 'invalid' ? 'expiry' : $sort;
            $this->actingAs($admin)->get(route('batches.index', ['sort' => $sort]))
                ->assertOk()
                ->assertViewHas('sort', $selected)
                ->assertViewHas('batches', fn ($batches) =>
                    $batches->pluck('id')->all() === $expected
                    && str_contains($batches->url(2), 'sort='.$selected));
        }
        $this->assertDatabaseHas('medicine_batches', ['id' => $a, 'remaining_quantity' => 10]);
        $this->assertDatabaseHas('medicine_batches', ['id' => $b, 'remaining_quantity' => 10]);
        $this->assertDatabaseHas('medicine_batches', ['id' => $c, 'remaining_quantity' => 10]);
    }
}
"""

backup = Path.home() / "apotek-backups" / ("sortir-" + datetime.now().strftime("%Y%m%d-%H%M%S-%f"))
for path in (controller, blade):
    dest = backup / path
    dest.parent.mkdir(parents=True, exist_ok=True)
    shutil.copy2(path, dest)
controller.write_text(c)
blade.write_text(v)
test.parent.mkdir(parents=True, exist_ok=True)
test.write_text(test_code)
print("Sortir stok dan tes berhasil ditambahkan.")
print("Cadangan:", backup)
