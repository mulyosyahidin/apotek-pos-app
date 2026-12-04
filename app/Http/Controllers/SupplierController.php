<?php

namespace App\Http\Controllers;

use App\Enums\SupplierStatus;
use App\Http\Requests\Supplier\StoreSupplierRequest;
use App\Http\Requests\Supplier\UpdateSupplierRequest;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Supplier;
use App\Services\ExpirySettings;
use Inertia\Inertia;

class SupplierController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $searchQuery = request('search');
        $status = request('status');
        $status = in_array($status, SupplierStatus::values(), true) ? $status : null;

        $suppliers = Supplier::with('province', 'regency')
            ->when($searchQuery, function ($query, $searchQuery) {
                return $query->where(function ($q) use ($searchQuery) {
                    $q->where('name', 'LIKE', '%'.$searchQuery.'%')
                        ->orWhereHas('province', function ($q) use ($searchQuery) {
                            $q->where('name', 'LIKE', '%'.$searchQuery.'%');
                        })
                        ->orWhereHas('regency', function ($q) use ($searchQuery) {
                            $q->where('name', 'LIKE', '%'.$searchQuery.'%');
                        });
                });
            })
            ->when($status, fn ($query) => $query->where('status', $status))
            ->orderBy('id')
            ->paginate($this->perPage());

        return Inertia::render('Suppliers/Index', [
            'items' => $suppliers->items(),
            'meta' => [
                'current_page' => $suppliers->currentPage(),
                'total_pages' => $suppliers->lastPage(),
                'per_page' => $suppliers->perPage(),
                'total_items' => $suppliers->total(),
            ],
            'success' => session('success'),
            'searchQuery' => $searchQuery,
            'status' => $status,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $provinces = Province::all();
        $regencies = Regency::all();

        return Inertia::render('Suppliers/Create', [
            'defaultReturnDays' => app(ExpirySettings::class)->defaultReturnDays(),
            'provinces' => $provinces,
            'regencies' => $regencies,
            'success' => session('success'),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreSupplierRequest $request)
    {
        Supplier::create($request->validated());

        return redirect()->route('suppliers.create')->with('success', 'Berhasil menambah data supplier');
    }

    /**
     * Display the specified resource.
     */
    public function show(Supplier $supplier)
    {
        $supplier->load('province:id,name', 'regency:id,name');

        // Main supplier or supplier of a goods receipt (product_supplier).
        $products = $supplier->suppliedProducts()
            ->orderBy('name')
            ->orderBy('id')
            ->with('unit:id,name')
            ->paginate(10, ['products.id', 'name', 'status', 'stock', 'unit_id', 'general_sell_price'])
            ->through(fn ($product) => [...$product->only(['id', 'name', 'status', 'stock', 'general_sell_price']), 'unit' => $product->unit->name]);

        return Inertia::render('Suppliers/Show', [
            'defaultReturnDays' => app(ExpirySettings::class)->defaultReturnDays(),
            'supplier' => $supplier,
            'products' => $products,
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Supplier $supplier)
    {
        $provinces = Province::all();
        $regencies = Regency::all();

        return Inertia::render('Suppliers/Edit', [
            'defaultReturnDays' => app(ExpirySettings::class)->defaultReturnDays(),
            'supplier' => $supplier,
            'provinces' => $provinces,
            'regencies' => $regencies,
            'success' => session('success'),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateSupplierRequest $request, Supplier $supplier)
    {
        $supplier->update($request->validated());

        return redirect()->route('suppliers.edit', $supplier)->with('success', 'Berhasil memperbarui data supplier');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Supplier $supplier)
    {
        $supplier->delete();

        return redirect()->route('suppliers.index')->with('success', 'Berhasil menghapus data supplier');
    }
}
