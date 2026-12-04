<?php

namespace App\Http\Controllers;

use App\Http\Requests\Pharmacist\PharmacistRequest;
use App\Models\Pharmacist;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Admin master data for pharmacists (apoteker) and their practice license
 * (SIPA). Making one the responsible pharmacist takes that role from the
 * previous one.
 */
class PharmacistController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $pharmacists = Pharmacist::ordered()->get();

        $pharmacists->each(fn (Pharmacist $pharmacist) => $pharmacist->setAttribute(
            'license_status',
            $pharmacist->licenseStatus(),
        ));

        return Inertia::render('Pharmacists/Index', [
            'items' => $pharmacists,
            'warningDays' => Pharmacist::LICENSE_WARNING_DAYS,
            'success' => session('success'),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return Inertia::render('Pharmacists/Create', [
            'responsibleName' => Pharmacist::where('is_responsible', true)->value('name'),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(PharmacistRequest $request)
    {
        DB::transaction(function () use ($request) {
            $pharmacist = Pharmacist::create($request->validated());

            $this->keepSingleResponsible($pharmacist);
        });

        return redirect()->route('pharmacists.index')->with('success', 'Berhasil menambah apoteker');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Pharmacist $pharmacist)
    {
        return Inertia::render('Pharmacists/Edit', [
            'pharmacist' => $pharmacist,
            'responsibleName' => Pharmacist::where('is_responsible', true)
                ->whereKeyNot($pharmacist->id)
                ->value('name'),
            'success' => session('success'),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(PharmacistRequest $request, Pharmacist $pharmacist)
    {
        DB::transaction(function () use ($request, $pharmacist) {
            $pharmacist->update($request->validated());

            $this->keepSingleResponsible($pharmacist);
        });

        return redirect()->route('pharmacists.edit', $pharmacist)->with('success', 'Berhasil memperbarui apoteker');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Pharmacist $pharmacist)
    {
        $pharmacist->delete();

        return redirect()->route('pharmacists.index')->with('success', 'Berhasil menghapus apoteker');
    }

    /**
     * When this pharmacist is now the responsible one, the others are not.
     */
    private function keepSingleResponsible(Pharmacist $pharmacist): void
    {
        if (! $pharmacist->is_responsible) {
            return;
        }

        Pharmacist::where('is_responsible', true)
            ->whereKeyNot($pharmacist->id)
            ->update(['is_responsible' => false]);
    }
}
