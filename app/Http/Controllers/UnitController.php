<?php

namespace App\Http\Controllers;

use App\Http\Requests\Unit\UnitRequest;
use App\Models\Unit;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Admin master data for units (satuan).
 *
 * A unit used by any product, deleted products included, can only be
 * deactivated: a deactivated unit is no longer offered in the product form,
 * but products keep it. Past sales keep the name they were sold in.
 */
class UnitController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $units = Unit::ordered()
            ->withCount([
                'products',
                'products as used_count' => fn ($query) => $query->withTrashed(),
                'packages',
            ])
            ->paginate($this->perPage());

        return Inertia::render('Units/Index', [
            'items' => $units->items(),
            'meta' => [
                'current_page' => $units->currentPage(),
                'total_pages' => $units->lastPage(),
                'per_page' => $units->perPage(),
                'total_items' => $units->total(),
            ],
            'success' => session('success'),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return Inertia::render('Units/Create', [
            'nextSortOrder' => (int) Unit::query()->max('sort_order') + 1,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(UnitRequest $request)
    {
        Unit::create($request->validated());

        return redirect()->route('units.index')->with('success', 'Berhasil menambah satuan');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Unit $unit)
    {
        return Inertia::render('Units/Edit', [
            'unit' => $unit,
            'success' => session('success'),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UnitRequest $request, Unit $unit)
    {
        $unit->update($request->validated());

        return redirect()->route('units.edit', $unit)->with('success', 'Berhasil memperbarui satuan');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Unit $unit)
    {
        if ($unit->products()->withTrashed()->exists() || $unit->packages()->exists()) {
            throw ValidationException::withMessages([
                'delete' => 'Satuan '.$unit->name.' sudah dipakai produk atau kemasan produk, jadi tidak bisa dihapus. Nonaktifkan saja.',
            ]);
        }

        $unit->delete();

        return redirect()->route('units.index')->with('success', 'Berhasil menghapus satuan');
    }
}
