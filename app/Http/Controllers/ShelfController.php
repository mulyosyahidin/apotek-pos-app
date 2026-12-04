<?php

namespace App\Http\Controllers;

use App\Http\Requests\Shelf\ShelfRequest;
use App\Models\Shelf;
use Inertia\Inertia;

/**
 * Admin master data for display locations (lokasi obat / etalase).
 *
 * A shelf only marks where products are displayed and keeps no history, so
 * it can be deleted even while products are on it: they just lose the mark.
 * A deactivated shelf is no longer offered in the product form, but products
 * keep it.
 */
class ShelfController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $shelves = Shelf::ordered()->withCount('products')->get();

        return Inertia::render('Shelves/Index', [
            'items' => $shelves,
            'success' => session('success'),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return Inertia::render('Shelves/Create', [
            'nextSortOrder' => (int) Shelf::query()->max('sort_order') + 1,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(ShelfRequest $request)
    {
        Shelf::create($request->validated());

        return redirect()->route('shelves.index')->with('success', 'Berhasil menambah etalase');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Shelf $shelf)
    {
        return Inertia::render('Shelves/Edit', [
            'shelf' => $shelf,
            'success' => session('success'),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(ShelfRequest $request, Shelf $shelf)
    {
        $shelf->update($request->validated());

        return redirect()->route('shelves.edit', $shelf)->with('success', 'Berhasil memperbarui etalase');
    }

    /**
     * Remove the specified resource from storage. Its products lose the mark
     * (product_shelf cascades).
     */
    public function destroy(Shelf $shelf)
    {
        $shelf->delete();

        return redirect()->route('shelves.index')->with('success', 'Berhasil menghapus etalase');
    }
}
