<?php

namespace App\Http\Controllers;

use App\Models\Medicine;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class MedicineController extends Controller
{public function index(Request $request)
{
    $barcodeReady = Schema::hasColumn('medicines', 'barcode');
    $medicines = Medicine::with('category')
        ->when($request->search, function ($query, $search) use ($barcodeReady) {
            $query->where('name', 'like', "%{$search}%")
                ->orWhere('medicine_code', 'like', "%{$search}%")
                ->orWhere('generic_name', 'like', "%{$search}%");
            if ($barcodeReady) {
                $query->orWhere('barcode', 'like', "%{$search}%");
            }
        })
        ->latest()
        ->paginate(10)
        ->withQueryString();

    return view('medicines.index', compact('medicines', 'barcodeReady'));
}

    public function create()
    {
        $categories = Category::where('is_active', true)->get();

        $barcodeReady = Schema::hasColumn('medicines', 'barcode');
        return view('medicines.create', compact('categories', 'barcodeReady'));
    }

public function store(Request $request)
{
    $data = $request->validate([
        'category_id' => 'nullable|exists:categories,id',
        'name' => 'required|string|max:255',
        'generic_name' => 'nullable|string|max:255',
        'unit' => 'required|string|max:50',
        'purchase_price' => 'required|numeric|min:0',
        'selling_price' => 'required|numeric|min:0',
        'minimum_stock' => 'required|integer|min:0',
        'description' => 'nullable|string',
        ...$this->barcodeRules(),
    ]);

    $lastMedicine = Medicine::orderByDesc('id')->first();

    $nextNumber = $lastMedicine
        ? ((int) substr($lastMedicine->medicine_code, 4)) + 1
        : 1;

    $medicineCode = 'OBAT' . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);

    $medicine = Medicine::create([
        'medicine_code' => $medicineCode,
        'category_id' => $request->category_id,
        'name' => $request->name,
        'generic_name' => $request->generic_name,
        'unit' => $request->unit,
        'purchase_price' => $request->purchase_price,
        'selling_price' => $request->selling_price,
        'minimum_stock' => $request->minimum_stock,
        'description' => $request->description,
        'is_active' => true,
        ...(Schema::hasColumn('medicines', 'barcode') ? array_intersect_key($data, ['barcode' => true]) : []),
    ]);
    $request->attributes->set('audit_target', 'medicine:'.$medicine->id);

    return redirect()
        ->route('medicines.index')
        ->with('success', 'Obat berhasil ditambahkan dengan kode ' . $medicineCode);
}

    public function edit(Medicine $medicine)
    {
        $categories = Category::where('is_active', true)->get();

        $barcodeReady = Schema::hasColumn('medicines', 'barcode');
        return view('medicines.edit', compact('medicine', 'categories', 'barcodeReady'));
    }

    public function update(Request $request, Medicine $medicine)
    {
        $data = $request->validate([
            'category_id' => 'nullable|exists:categories,id',
            'name' => 'required|string|max:255',
            'generic_name' => 'nullable|string|max:255',
            'unit' => 'required|string|max:50',
            'purchase_price' => 'required|numeric|min:0',
            'selling_price' => 'required|numeric|min:0',
            'minimum_stock' => 'required|integer|min:0',
            'description' => 'nullable|string',
            ...$this->barcodeRules($medicine),
        ]);

        if (!Schema::hasColumn('medicines', 'barcode')) unset($data['barcode']);
        $medicine->update($data);

        return redirect()->route('medicines.index')
            ->with('success', 'Data obat berhasil diperbarui.');
    }

    public function destroy(Medicine $medicine)
    {
        if ($medicine->saleDetails()->exists()) {
            return back()->withErrors([
                'medicine' => 'Obat sudah memiliki riwayat transaksi.',
            ]);
        }

        $medicine->delete();

        return back()->with('success', 'Obat berhasil dihapus.');
    }

    private function barcodeRules(?Medicine $medicine = null): array
    {
        if (!Schema::hasColumn('medicines', 'barcode')) {
            return ['barcode' => 'prohibited'];
        }

        $barcode = Rule::unique('medicines', 'barcode');
        $code = Rule::unique('medicines', 'medicine_code');
        if ($medicine) {
            $barcode->ignore($medicine->id);
            $code->ignore($medicine->id);
        }
        // Internal generated OBAT codes are reserved; barcode stays a string, including leading zeroes.
        return ['barcode' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]+$/D',
            'not_regex:/^OBAT[0-9]+$/i', $barcode, $code]];
    }
}