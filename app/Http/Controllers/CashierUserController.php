<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Requests\CashierUser\StoreCashierUserRequest;
use App\Http\Requests\CashierUser\UpdateCashierUserRequest;
use App\Models\User;
use Inertia\Inertia;

class CashierUserController extends Controller
{
    /**
     * Display a listing of cashier users.
     */
    public function index()
    {
        $searchQuery = request('search');

        $cashiers = User::query()
            ->where('role', UserRole::CASHIER->value)
            ->when($searchQuery, function ($query, $searchQuery) {
                $query->where(function ($query) use ($searchQuery) {
                    $query->where('name', 'LIKE', '%'.$searchQuery.'%')
                        ->orWhere('email', 'LIKE', '%'.$searchQuery.'%');
                });
            })
            ->latest()
            ->paginate($this->perPage());

        return Inertia::render('Cashiers/Index', [
            'items' => $cashiers->items(),
            'meta' => [
                'current_page' => $cashiers->currentPage(),
                'total_pages' => $cashiers->lastPage(),
                'per_page' => $cashiers->perPage(),
                'total_items' => $cashiers->total(),
            ],
            'success' => session('success'),
            'searchQuery' => $searchQuery,
        ]);
    }

    /**
     * Show the form for creating a cashier user.
     */
    public function create()
    {
        return Inertia::render('Cashiers/Create', [
            'success' => session('success'),
        ]);
    }

    /**
     * Store a newly created cashier user in storage.
     */
    public function store(StoreCashierUserRequest $request)
    {
        $validated = $request->validated();

        // The admin vouches for the account, so its email counts as verified.
        // forceFill: email_verified_at is not mass assignable.
        (new User([
            ...$validated,
            'role' => UserRole::CASHIER,
        ]))->forceFill(['email_verified_at' => now()])->save();

        return redirect()->route('cashiers.create')->with('success', 'Berhasil menambah data kasir');
    }

    /**
     * Display the specified cashier user.
     */
    public function show(User $cashier)
    {
        abort_unless($cashier->role === UserRole::CASHIER, 404);

        return Inertia::render('Cashiers/Show', [
            'cashier' => $cashier,
            'success' => session('success'),
        ]);
    }

    /**
     * Show the form for editing the specified cashier user.
     */
    public function edit(User $cashier)
    {
        abort_unless($cashier->role === UserRole::CASHIER, 404);

        return Inertia::render('Cashiers/Edit', [
            'cashier' => $cashier,
            'success' => session('success'),
        ]);
    }

    /**
     * Update the specified cashier user in storage.
     */
    public function update(UpdateCashierUserRequest $request, User $cashier)
    {
        $validated = $request->validated();

        if (blank($validated['password'] ?? null)) {
            unset($validated['password']);
        }

        $cashier->update([
            ...$validated,
            'role' => UserRole::CASHIER,
        ]);

        return redirect()->route('cashiers.edit', $cashier)->with('success', 'Berhasil memperbarui data kasir');
    }

    /**
     * Deactivate a cashier so they can no longer log in.
     */
    public function deactivate(User $cashier)
    {
        abort_unless($cashier->role === UserRole::CASHIER, 404);

        $cashier->forceFill(['is_active' => false])->save();

        return redirect()->back()->with('success', 'Kasir '.$cashier->name.' telah dinonaktifkan');
    }

    /**
     * Re-activate a previously deactivated cashier.
     */
    public function activate(User $cashier)
    {
        abort_unless($cashier->role === UserRole::CASHIER, 404);

        $cashier->forceFill(['is_active' => true])->save();

        return redirect()->back()->with('success', 'Kasir '.$cashier->name.' telah diaktifkan kembali');
    }
}
