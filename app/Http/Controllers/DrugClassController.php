<?php

namespace App\Http\Controllers;

use App\Http\Requests\DrugClass\DrugClassRequest;
use App\Models\DrugClass;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Admin master data for drug classes (golongan obat).
 *
 * A class used by any product, deleted products included, can only be
 * deactivated: a deactivated class is no longer offered in the product form,
 * but products keep it.
 */
class DrugClassController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $drugClasses = DrugClass::ordered()
            ->withCount([
                'products',
                'products as used_count' => fn ($query) => $query->withTrashed(),
            ])
            ->get();

        return Inertia::render('DrugClasses/Index', [
            'items' => $drugClasses,
            'success' => session('success'),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return Inertia::render('DrugClasses/Create', [
            'nextSortOrder' => (int) DrugClass::query()->max('sort_order') + 1,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(DrugClassRequest $request)
    {
        DrugClass::create($request->validated());

        return redirect()->route('drug-classes.index')->with('success', 'Berhasil menambah golongan obat');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(DrugClass $drugClass)
    {
        return Inertia::render('DrugClasses/Edit', [
            'drugClass' => $drugClass,
            'success' => session('success'),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(DrugClassRequest $request, DrugClass $drugClass)
    {
        $drugClass->update($request->validated());

        return redirect()->route('drug-classes.edit', $drugClass)->with('success', 'Berhasil memperbarui golongan obat');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(DrugClass $drugClass)
    {
        if ($drugClass->products()->withTrashed()->exists()) {
            throw ValidationException::withMessages([
                'delete' => 'Golongan obat '.$drugClass->name.' sudah dipakai produk, jadi tidak bisa dihapus. Nonaktifkan saja.',
            ]);
        }

        $drugClass->delete();

        return redirect()->route('drug-classes.index')->with('success', 'Berhasil menghapus golongan obat');
    }
}
