<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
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
            ->paginate();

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
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email',
            'password' => ['required', 'confirmed', Password::defaults()],
        ], [
            'name.required' => 'Nama tidak boleh kosong',
            'email.required' => 'Email tidak boleh kosong',
            'email.email' => 'Format email tidak valid',
            'email.unique' => 'Email sudah digunakan',
            'password.required' => 'Password tidak boleh kosong',
            'password.confirmed' => 'Konfirmasi password tidak sesuai',
        ]);

        $cashier = User::create([
            ...$validated,
            'role' => UserRole::CASHIER,
        ]);

        return redirect()->route('cashiers.create')->with(
            'success',
            'Berhasil menambah data kasir'.$this->sendVerificationEmail($cashier)
        );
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
    public function update(Request $request, User $cashier)
    {
        abort_unless($cashier->role === UserRole::CASHIER, 404);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email,'.$cashier->id,
            'password' => ['nullable', 'confirmed', Password::defaults()],
        ], [
            'name.required' => 'Nama tidak boleh kosong',
            'email.required' => 'Email tidak boleh kosong',
            'email.email' => 'Format email tidak valid',
            'email.unique' => 'Email sudah digunakan',
            'password.confirmed' => 'Konfirmasi password tidak sesuai',
        ]);

        if (blank($validated['password'] ?? null)) {
            unset($validated['password']);
        }

        $cashier->fill([
            ...$validated,
            'role' => UserRole::CASHIER,
        ]);

        // A changed address is unverified until its owner confirms it again.
        $emailChanged = $cashier->isDirty('email');
        if ($emailChanged) {
            $cashier->email_verified_at = null;
        }

        $cashier->save();

        return redirect()->route('cashiers.edit', $cashier)->with(
            'success',
            'Berhasil memperbarui data kasir'.($emailChanged ? $this->sendVerificationEmail($cashier) : '')
        );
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

    /**
     * Send the verification link. A mail failure must not undo the saved
     * cashier, so it is reported and the admin is told to retry.
     */
    private function sendVerificationEmail(User $cashier): string
    {
        try {
            $cashier->sendEmailVerificationNotification();
        } catch (\Throwable $e) {
            report($e);

            return '. Email verifikasi gagal dikirim, periksa pengaturan email';
        }

        return '. Email verifikasi telah dikirim ke '.$cashier->email;
    }
}
