from pathlib import Path
from datetime import datetime
import shutil

controller = Path("app/Http/Controllers/StockMovementController.php")
blade = Path("resources/views/stock-movements/index.blade.php")
test = Path("tests/Feature/StockMovementFilterTest.php")

def replace_once(text, old, new):
    if text.count(old) != 1:
        raise SystemExit("Kode berbeda dari versi yang diperiksa. Tidak ada file diubah.")
    return text.replace(old, new, 1)

if test.exists():
    raise SystemExit("StockMovementFilterTest.php sudah ada. Tidak ada file diubah.")

c = controller.read_text()
v = blade.read_text()

c = replace_once(c, r"use App\Models\StockMovement;", r"""use App\Models\StockMovement;
use Illuminate\Http\Request;""")
c = replace_once(c, """    public function index()
    {
        $movements = StockMovement::with([
            'medicine',
            'medicineBatch',
            'user'
        ])->latest()->paginate(15);

        return view('stock-movements.index', compact('movements'));
    }""", """    public function index(Request $request)
    {
        $endRules = ['nullable', 'date_format:Y-m-d'];
        if ($request->filled('start_date')) {
            $endRules[] = 'after_or_equal:start_date';
        }

        $filters = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => $endRules,
        ], [
            'start_date.date_format' => 'Tanggal awal tidak valid.',
            'end_date.date_format' => 'Tanggal akhir tidak valid.',
            'end_date.after_or_equal' => 'Tanggal akhir tidak boleh sebelum tanggal awal.',
        ]);

        $query = StockMovement::with(['medicine', 'medicineBatch', 'user']);

        if (!empty($filters['start_date'])) {
            $query->whereDate('moved_at', '>=', $filters['start_date']);
        }

        if (!empty($filters['end_date'])) {
            $query->whereDate('moved_at', '<=', $filters['end_date']);
        }

        $movements = $query->orderByDesc('moved_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->appends(array_filter($filters));

        return view('stock-movements.index', compact('movements', 'filters'));
    }""")

v = replace_once(v, """    <h1>Pergerakan Stok</h1>

    <table class="table">""", """    <h1 class="mb-3">Pergerakan Stok</h1>

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('stock-movements.index') }}" class="row g-3 align-items-start">
                <div class="col-md-3">
                    <label for="start_date" class="form-label">Tanggal awal</label>
                    <input type="date" name="start_date" id="start_date" class="form-control @error('start_date') is-invalid @enderror"
                           value="{{ old('start_date', $filters['start_date'] ?? '') }}">
                    @error('start_date')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-3">
                    <label for="end_date" class="form-label">Tanggal akhir</label>
                    <input type="date" name="end_date" id="end_date" class="form-control @error('end_date') is-invalid @enderror"
                           value="{{ old('end_date', $filters['end_date'] ?? '') }}">
                    @error('end_date')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-6 d-flex gap-2 align-self-center flex-wrap mt-md-4">
                    <button type="submit" class="btn btn-primary">Tampilkan</button>
                    <a href="{{ route('stock-movements.index') }}" class="btn btn-outline-secondary">Semua tanggal</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body">
            <div class="mb-3 text-muted">
                Menampilkan {{ $movements->firstItem() ?? 0 }}–{{ $movements->lastItem() ?? 0 }}
                dari {{ $movements->total() }} pergerakan stok (20 per halaman)
            </div>
            <div class="table-responsive">
    <table class="table table-bordered table-striped align-middle">""")
v = replace_once(v, """                <th>Tanggal</th>
                <th>Obat</th>""", """                <th>No.</th>
                <th>Tanggal</th>
                <th>Obat</th>""")
v = replace_once(v, """                    <td>{{ $movement->created_at->format('d/m/Y H:i') }}</td>""", """                    <td>{{ $movements->firstItem() + $loop->index }}</td>
                    <td>{{ $movement->moved_at?->format('d/m/Y H:i') ?? '-' }}</td>""")
v = replace_once(v, """                    <td>{{ $movement->type }}</td>""", """                    <td>
                        @if($movement->movement_type === 'in')
                            <span class="badge bg-success">Masuk</span>
                        @elseif($movement->movement_type === 'out')
                            <span class="badge bg-danger">Keluar</span>
                        @else
                            {{ $movement->movement_type ?? '-' }}
                        @endif
                    </td>""")
v = replace_once(v, """                <tr><td colspan="5">Belum ada data.</td></tr>""", """                <tr><td colspan="6" class="text-center">Tidak ada pergerakan stok pada periode ini.</td></tr>""")
v = replace_once(v, """    </table>
</div>""", """    </table>
            </div>
            {{ $movements->links('pagination::bootstrap-5') }}
        </div>
    </div>
</div>""")

test_code = r"""<?php

namespace Tests\Feature;

use App\Models\Medicine;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockMovementFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('Run with SQLite :memory: only.');
        }
    }

    private function fixture(): array
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $medicine = Medicine::create([
            'medicine_code' => 'MOV-TEST',
            'name' => 'Obat Uji',
        ]);
        $create = fn ($date, $type = 'in') => StockMovement::create([
            'medicine_id' => $medicine->id,
            'user_id' => $admin->id,
            'movement_type' => $type,
            'quantity' => 1,
            'moved_at' => $date,
        ])->id;

        $before = $create('2026-12-09 23:59:59');
        $within = [$create('2026-12-10 00:00:00')];
        for ($i = 0; $i < 20; $i++) {
            $within[] = $create('2026-12-11 12:00:00', 'out');
        }
        $within[] = $create('2026-12-12 23:59:59');
        $after = $create('2026-12-13 00:00:00');

        return [$admin, $before, $within, $after];
    }

    public function test_date_filter_is_inclusive_and_paginated_by_twenty(): void
    {
        [$admin, $before, $within, $after] = $this->fixture();
        $this->actingAs($admin);

        $filters = ['start_date' => '2026-12-10', 'end_date' => '2026-12-12'];
        $expected = array_reverse($within);

        $this->get(route('stock-movements.index', $filters))
            ->assertOk()
            ->assertSee('Tanggal awal')
            ->assertSee('Tanggal akhir')
            ->assertSee('12/12/2026 23:59')
            ->assertSee('Keluar')
            ->assertViewHas('movements', fn ($paginator) =>
                $paginator->perPage() === 20
                && $paginator->total() === 22
                && $paginator->pluck('id')->all() === array_slice($expected, 0, 20)
                && str_contains($paginator->url(2), 'start_date=2026-12-10')
                && str_contains($paginator->url(2), 'end_date=2026-12-12'));

        $this->get(route('stock-movements.index', $filters + ['page' => 2]))
            ->assertOk()
            ->assertViewHas('movements', fn ($paginator) =>
                $paginator->pluck('id')->all() === array_slice($expected, 20));
        $this->assertDatabaseCount('stock_movements', 24);
    }

    public function test_unfiltered_and_one_sided_date_ranges(): void
    {
        [$admin, $before, $within, $after] = $this->fixture();
        $this->actingAs($admin);

        foreach ([
            [[], 24],
            [['start_date' => '2026-12-12'], 2],
            [['end_date' => '2026-12-10'], 2],
            [['start_date' => '2026-12-11', 'end_date' => '2026-12-11'], 20],
        ] as [$filters, $total]) {
            $this->get(route('stock-movements.index', $filters))
                ->assertOk()
                ->assertViewHas('movements', fn ($paginator) =>
                    $paginator->total() === $total && $paginator->perPage() === 20);
        }
    }

    public function test_invalid_date_ranges_are_rejected(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->from(route('stock-movements.index'))
            ->get(route('stock-movements.index', [
                'start_date' => '2026-12-12',
                'end_date' => '2026-12-10',
            ]))
            ->assertRedirect(route('stock-movements.index'))
            ->assertSessionHasErrors('end_date');

        $this->from(route('stock-movements.index'))
            ->get(route('stock-movements.index', ['start_date' => 'invalid']))
            ->assertSessionHasErrors('start_date');
    }
}
"""

backup = Path.home() / "apotek-backups" / ("pergerakan-stok-" + datetime.now().strftime("%Y%m%d-%H%M%S-%f"))
for path in (controller, blade):
    dest = backup / path
    dest.parent.mkdir(parents=True, exist_ok=True)
    shutil.copy2(path, dest)
controller.write_text(c)
blade.write_text(v)
test.parent.mkdir(parents=True, exist_ok=True)
test.write_text(test_code)
print("Filter tanggal dan 20 baris per halaman berhasil ditambahkan.")
print("Cadangan:", backup)
