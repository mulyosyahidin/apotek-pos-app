<?php

namespace App\Http\Controllers;

use App\Models\PaymentMethod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Admin master data for payment methods (Tunai, QRIS, Transfer, ...).
 *
 * Exactly one method is the default: it is preselected at the cashier, so it
 * is always active and cannot be deleted. Another method becomes the default
 * by marking it so. A method already used by sales can only be deactivated;
 * old sales keep the name they were paid with.
 */
class PaymentMethodController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $paymentMethods = PaymentMethod::ordered()
            ->withCount('transactions')
            ->get();

        return Inertia::render('PaymentMethods/Index', [
            'items' => $paymentMethods,
            'success' => session('success'),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return Inertia::render('PaymentMethods/Create', [
            'nextSortOrder' => (int) PaymentMethod::query()->max('sort_order') + 1,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate($this->rules(), $this->messages());

        $this->guardDefault($validated);

        DB::transaction(function () use ($validated) {
            $paymentMethod = PaymentMethod::create($validated);

            $this->makeOnlyDefault($paymentMethod);
        });

        return redirect()->route('payment-methods.index')->with('success', 'Berhasil menambah metode pembayaran');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(PaymentMethod $paymentMethod)
    {
        return Inertia::render('PaymentMethods/Edit', [
            'paymentMethod' => $paymentMethod,
            'success' => session('success'),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, PaymentMethod $paymentMethod)
    {
        $validated = $request->validate($this->rules($paymentMethod), $this->messages());

        // The default can only move by marking another method as default.
        if ($paymentMethod->is_default && ! $validated['is_default']) {
            throw ValidationException::withMessages([
                'is_default' => 'Harus ada satu metode default. Jadikan metode lain sebagai default untuk mengganti.',
            ]);
        }

        $this->guardDefault($validated);

        DB::transaction(function () use ($paymentMethod, $validated) {
            $paymentMethod->update($validated);

            $this->makeOnlyDefault($paymentMethod);
        });

        return redirect()->route('payment-methods.edit', $paymentMethod)->with('success', 'Berhasil memperbarui metode pembayaran');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(PaymentMethod $paymentMethod)
    {
        if ($paymentMethod->is_default) {
            throw ValidationException::withMessages([
                'delete' => 'Metode pembayaran default tidak bisa dihapus.',
            ]);
        }

        if ($paymentMethod->transactions()->exists()) {
            throw ValidationException::withMessages([
                'delete' => 'Metode pembayaran '.$paymentMethod->name.' sudah dipakai di transaksi, jadi tidak bisa dihapus. Nonaktifkan saja.',
            ]);
        }

        $paymentMethod->delete();

        return redirect()->route('payment-methods.index')->with('success', 'Berhasil menghapus metode pembayaran');
    }

    /**
     * The default is preselected at the cashier, so it must stay active.
     *
     * @param  array<string, mixed>  $validated
     */
    private function guardDefault(array $validated): void
    {
        if ($validated['is_default'] && ! $validated['is_active']) {
            throw ValidationException::withMessages([
                'is_active' => 'Metode pembayaran default harus aktif.',
            ]);
        }
    }

    /**
     * When this method is the default, no other one is.
     */
    private function makeOnlyDefault(PaymentMethod $paymentMethod): void
    {
        if ($paymentMethod->is_default) {
            PaymentMethod::whereKeyNot($paymentMethod->id)
                ->where('is_default', true)
                ->update(['is_default' => false]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(?PaymentMethod $paymentMethod = null): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:50',
                Rule::unique('payment_methods', 'name')->ignore($paymentMethod?->id),
            ],
            'gives_change' => 'required|boolean',
            'is_default' => 'required|boolean',
            'is_active' => 'required|boolean',
            'sort_order' => 'required|integer|min:0|max:65535',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'name.required' => 'Nama tidak boleh kosong',
            'name.string' => 'Nama harus berupa teks',
            'name.max' => 'Nama maksimal 50 karakter',
            'name.unique' => 'Nama metode pembayaran sudah dipakai',

            'gives_change.required' => 'Pilihan kembalian tidak boleh kosong',
            'gives_change.boolean' => 'Pilihan kembalian tidak valid',

            'is_default.required' => 'Pilihan default tidak boleh kosong',
            'is_default.boolean' => 'Pilihan default tidak valid',

            'is_active.required' => 'Status tidak boleh kosong',
            'is_active.boolean' => 'Status tidak valid',

            'sort_order.required' => 'Urutan tidak boleh kosong',
            'sort_order.integer' => 'Urutan harus berupa angka bulat',
            'sort_order.min' => 'Urutan minimal 0',
            'sort_order.max' => 'Urutan maksimal 65535',
        ];
    }
}
