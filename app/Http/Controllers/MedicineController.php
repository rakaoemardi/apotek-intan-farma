<?php

namespace App\Http\Controllers;

use App\Models\Medicine;
use App\Models\Category;
use Illuminate\Http\Request;

class MedicineController extends Controller
{public function index(Request $request)
{
    $medicines = Medicine::with('category')
        ->when($request->search, function ($query, $search) {
            $query->where('name', 'like', "%{$search}%")
                ->orWhere('medicine_code', 'like', "%{$search}%")
                ->orWhere('generic_name', 'like', "%{$search}%");
        })
        ->latest()
        ->paginate(10)
        ->withQueryString();

    return view('medicines.index', compact('medicines'));
}

    public function create()
    {
        $categories = Category::where('is_active', true)->get();

        return view('medicines.create', compact('categories'));
    }

public function store(Request $request)
{
    $request->validate([
        'category_id' => 'nullable|exists:categories,id',
        'name' => 'required|string|max:255',
        'generic_name' => 'nullable|string|max:255',
        'unit' => 'required|string|max:50',
        'purchase_price' => 'required|numeric|min:0',
        'selling_price' => 'required|numeric|min:0',
        'minimum_stock' => 'required|integer|min:0',
        'description' => 'nullable|string',
    ]);

    $lastMedicine = Medicine::orderByDesc('id')->first();

    $nextNumber = $lastMedicine
        ? ((int) substr($lastMedicine->medicine_code, 4)) + 1
        : 1;

    $medicineCode = 'OBAT' . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);

    Medicine::create([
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
    ]);

    return redirect()
        ->route('medicines.index')
        ->with('success', 'Obat berhasil ditambahkan dengan kode ' . $medicineCode);
}

    public function edit(Medicine $medicine)
    {
        $categories = Category::where('is_active', true)->get();

        return view('medicines.edit', compact('medicine', 'categories'));
    }

    public function update(Request $request, Medicine $medicine)
    {
        $data = $request->validate([
            'medicine_code' => 'required|unique:medicines,medicine_code,' . $medicine->id,
            'category_id' => 'nullable|exists:categories,id',
            'name' => 'required|string|max:255',
            'generic_name' => 'nullable|string|max:255',
            'unit' => 'required|string|max:50',
            'purchase_price' => 'required|numeric|min:0',
            'selling_price' => 'required|numeric|min:0',
            'minimum_stock' => 'required|integer|min:0',
            'description' => 'nullable|string',
        ]);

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
}