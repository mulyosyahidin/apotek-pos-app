<?php

namespace App\Http\Controllers;

use App\Http\Requests\DrugCategory\DrugCategoryRequest;
use App\Models\DrugCategory;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Admin master data for drug categories (kategori obat).
 *
 * A category used by any product, deleted products included, can only be
 * deactivated: a deactivated category is no longer offered in the product form,
 * but products keep it.
 */
class DrugCategoryController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $drugCategories = DrugCategory::ordered()
            ->withCount([
                'products',
                'products as used_count' => fn ($query) => $query->withTrashed(),
            ])
            ->paginate($this->perPage());

        return Inertia::render('DrugCategories/Index', [
            'items' => $drugCategories->items(),
            'meta' => [
                'current_page' => $drugCategories->currentPage(),
                'total_pages' => $drugCategories->lastPage(),
                'per_page' => $drugCategories->perPage(),
                'total_items' => $drugCategories->total(),
            ],
            'success' => session('success'),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return Inertia::render('DrugCategories/Create', [
            'nextSortOrder' => (int) DrugCategory::query()->max('sort_order') + 1,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(DrugCategoryRequest $request)
    {
        DrugCategory::create($request->validated());

        return redirect()->route('drug-categories.index')->with('success', 'Berhasil menambah kategori obat');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(DrugCategory $drugCategory)
    {
        return Inertia::render('DrugCategories/Edit', [
            'drugCategory' => $drugCategory,
            'success' => session('success'),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(DrugCategoryRequest $request, DrugCategory $drugCategory)
    {
        $drugCategory->update($request->validated());

        return redirect()->route('drug-categories.edit', $drugCategory)->with('success', 'Berhasil memperbarui kategori obat');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(DrugCategory $drugCategory)
    {
        if ($drugCategory->products()->withTrashed()->exists()) {
            throw ValidationException::withMessages([
                'delete' => 'Kategori obat '.$drugCategory->name.' sudah dipakai produk, jadi tidak bisa dihapus. Nonaktifkan saja.',
            ]);
        }

        $drugCategory->delete();

        return redirect()->route('drug-categories.index')->with('success', 'Berhasil menghapus kategori obat');
    }
}
