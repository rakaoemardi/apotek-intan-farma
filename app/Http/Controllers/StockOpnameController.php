<?php

namespace App\Http\Controllers;

use App\Models\MedicineBatch;
use App\Models\StockMovement;
use App\Models\StockOpname;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class StockOpnameController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeAdmin($request);
        $ready = Schema::hasTable('stock_opnames');
        if (!$ready) {
            return view('opnames.index', compact('ready'));
        }
        $search = $request->validate(['search' => 'nullable|string|max:100'])['search'] ?? '';
        $batches = MedicineBatch::with('medicine')
            ->whereHas('medicine', function ($query) use ($search) {
                if ($search !== '') {
                    $query->where(function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                            ->orWhere('medicine_code', 'like', "%{$search}%");
                    });
                }
            })
            ->orderBy('expiry_date')->orderBy('id')->paginate(15)->withQueryString();
        $history = StockOpname::orderByDesc('counted_at')->orderByDesc('id')
            ->paginate(20, ['*'], 'history')->withQueryString();
        return view('opnames.index', compact('ready', 'batches', 'history', 'search'));
    }

    public function store(Request $request, MedicineBatch $batch)
    {
        $this->authorizeAdmin($request);
        abort_unless(Schema::hasTable('stock_opnames'), 503, 'Migrasi stok opname belum dijalankan.');
        $data = $request->validate([
            'expected_quantity' => 'required|integer|min:0|max:2147483647',
            'counted_quantity' => 'required|integer|min:0|max:2147483647',
            'notes' => 'required|string|max:500',
            'request_token' => 'required|uuid',
        ]);

        $opname = DB::transaction(function () use ($request, $batch, $data) {
            // A no-op update acquires the SQLite write lock before reading current stock.
            $lock = MedicineBatch::whereKey($batch->id)->toBase()->update(['id' => DB::raw('id')]);
            if ($lock !== 1) {
                throw ValidationException::withMessages(['counted_quantity' => 'Entri stok tidak ditemukan.']);
            }
            $existing = StockOpname::where('request_token', $data['request_token'])->first();
            if ($existing) {
                throw ValidationException::withMessages(['counted_quantity' => 'Opname ini sudah disimpan. Muat ulang halaman.']);
            }
            $current = MedicineBatch::with('medicine')->findOrFail($batch->id);
            $expected = (int) $data['expected_quantity'];
            $counted = (int) $data['counted_quantity'];
            if ((int) $current->remaining_quantity !== $expected) {
                throw ValidationException::withMessages(['counted_quantity' => 'Stok telah berubah sejak halaman dibuka. Muat ulang lalu hitung kembali.']);
            }
            $difference = $counted - $expected;
            $opname = StockOpname::create([
                'medicine_batch_id' => $current->id, 'medicine_id' => $current->medicine_id,
                'user_id' => $request->user()->id, 'medicine_name' => $current->medicine->name,
                'medicine_code' => $current->medicine->medicine_code, 'user_name' => $request->user()->name,
                'received_date' => $current->received_date, 'expiry_date' => $current->expiry_date,
                'expected_quantity' => $expected, 'counted_quantity' => $counted,
                'difference' => $difference, 'notes' => $data['notes'], 'counted_at' => now(),
                'request_token' => $data['request_token'],
            ]);
            if ($difference !== 0) {
                $changed = MedicineBatch::whereKey($current->id)
                    ->where('remaining_quantity', $expected)->update(['remaining_quantity' => $counted]);
                if ($changed !== 1) {
                    throw ValidationException::withMessages(['counted_quantity' => 'Stok berubah. Ulangi opname.']);
                }
                StockMovement::create([
                    'medicine_id' => $current->medicine_id, 'medicine_batch_id' => $current->id,
                    'user_id' => $request->user()->id, 'movement_type' => $difference > 0 ? 'in' : 'out',
                    'quantity' => abs($difference), 'reference_type' => 'stock_opname',
                    'reference_id' => $opname->id, 'notes' => 'Penyesuaian stok opname #'.$opname->id,
                    'moved_at' => now(),
                ]);
            }
            return $opname;
        }, 5);

        $request->attributes->set('audit_target', 'opname:'.$opname->id.'; stok:'.$batch->id);
        return redirect()->route('opnames.index')->with('success', 'Stok opname #'.$opname->id.' berhasil disimpan.');
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->role === 'admin' && $request->user()?->is_active, 403);
    }
}
