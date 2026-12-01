<?php

namespace App\Http\Controllers;

use App\Models\CustomerType;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Admin master data for customer types (Umum, Medis, ...).
 *
 * The default type is fixed: its price is products.general_sell_price and the
 * other types fall back to it, so it can be renamed but never deactivated or
 * deleted. A type that is already used by prices or sales can only be
 * deactivated; old sales keep the name they were sold with.
 */
class CustomerTypeController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $customerTypes = CustomerType::ordered()
            ->withCount(['productPrices', 'transactions'])
            ->get();

        return Inertia::render('CustomerTypes/Index', [
            'items' => $customerTypes,
            'success' => session('success'),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return Inertia::render('CustomerTypes/Create', [
            'nextSortOrder' => (int) CustomerType::query()->max('sort_order') + 1,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate($this->rules(), $this->messages());

        CustomerType::create([
            ...$validated,
            'is_default' => false,
        ]);

        return redirect()->route('customer-types.index')->with('success', 'Berhasil menambah tipe pembeli');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(CustomerType $customerType)
    {
        return Inertia::render('CustomerTypes/Edit', [
            'customerType' => $customerType,
            'success' => session('success'),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, CustomerType $customerType)
    {
        $validated = $request->validate($this->rules($customerType), $this->messages());

        if ($customerType->is_default && ! $validated['is_active']) {
            throw ValidationException::withMessages([
                'is_active' => 'Tipe pembeli default tidak bisa dinonaktifkan, karena harganya menjadi harga dasar tipe lain.',
            ]);
        }

        $customerType->update($validated);

        return redirect()->route('customer-types.edit', $customerType)->with('success', 'Berhasil memperbarui tipe pembeli');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(CustomerType $customerType)
    {
        if ($customerType->is_default) {
            throw ValidationException::withMessages([
                'delete' => 'Tipe pembeli default tidak bisa dihapus.',
            ]);
        }

        if ($customerType->transactions()->exists() || $customerType->productPrices()->exists()) {
            throw ValidationException::withMessages([
                'delete' => 'Tipe pembeli '.$customerType->name.' sudah dipakai di transaksi atau harga produk, jadi tidak bisa dihapus. Nonaktifkan saja.',
            ]);
        }

        $customerType->delete();

        return redirect()->route('customer-types.index')->with('success', 'Berhasil menghapus tipe pembeli');
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(?CustomerType $customerType = null): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:50',
                Rule::unique('customer_types', 'name')->ignore($customerType?->id),
            ],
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
            'name.unique' => 'Nama tipe pembeli sudah dipakai',

            'is_active.required' => 'Status tidak boleh kosong',
            'is_active.boolean' => 'Status tidak valid',

            'sort_order.required' => 'Urutan tidak boleh kosong',
            'sort_order.integer' => 'Urutan harus berupa angka bulat',
            'sort_order.min' => 'Urutan minimal 0',
            'sort_order.max' => 'Urutan maksimal 65535',
        ];
    }
}
