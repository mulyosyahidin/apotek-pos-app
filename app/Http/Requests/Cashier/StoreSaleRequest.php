<?php

namespace App\Http\Requests\Cashier;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:32',
            'phone_number' => 'nullable|max:16',
            'customer_type_id' => [
                'required',
                'integer',
                Rule::exists('customer_types', 'id')->where('is_active', true),
            ],
            'payment_type' => 'required|string|in:paid-off',
            // Optional: a sale sent without it is recorded with the default method.
            'payment_method_id' => [
                'nullable',
                'integer',
                Rule::exists('payment_methods', 'id')->where('is_active', true),
            ],
            // Optional: a sale sent without it is recorded as exact payment.
            'paid_amount' => 'nullable|numeric|min:0',
            'items' => 'required|array',
            'items.*.id' => 'required|integer|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1|max:'.Product::MAX_STOCK,
            // The package sold; empty for the base unit. Checked against the product when saving.
            'items.*.product_unit_id' => 'nullable|integer',
            // The unit the cashier saw; a base unit split since then is refused.
            'items.*.unit' => 'nullable|string|max:30',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama pelanggan tidak boleh kosong',
            'name.string' => 'Nama pelanggan harus berupa teks',
            'name.max' => 'Nama pelanggan maksimal 32 karakter',

            'phone_number.max' => 'Nomor telepon maksimal 16 karakter',

            'customer_type_id.required' => 'Tipe pembeli tidak boleh kosong',
            'customer_type_id.integer' => 'Tipe pembeli tidak valid',
            'customer_type_id.exists' => 'Tipe pembeli tidak ditemukan atau sudah nonaktif',

            'payment_type.required' => 'Tipe pembayaran tidak boleh kosong',
            'payment_type.string' => 'Tipe pembayaran harus berupa teks',
            'payment_type.in' => 'Tipe pembayaran harus "paid-off"',

            'payment_method_id.integer' => 'Metode pembayaran tidak valid',
            'payment_method_id.exists' => 'Metode pembayaran tidak ditemukan atau sudah nonaktif',

            'paid_amount.numeric' => 'Uang bayar harus berupa angka',
            'paid_amount.min' => 'Uang bayar tidak boleh negatif',

            'items.required' => 'Daftar item tidak boleh kosong',
            'items.array' => 'Format items harus berupa array',

            'items.*.id.required' => 'ID produk pada setiap item tidak boleh kosong',
            'items.*.id.integer' => 'ID produk harus berupa angka',
            'items.*.id.exists' => 'Produk dengan ID tersebut tidak ditemukan',

            'items.*.quantity.required' => 'Jumlah item tidak boleh kosong',
            'items.*.quantity.integer' => 'Jumlah item harus berupa angka',
            'items.*.quantity.min' => 'Jumlah item minimal 1',
            'items.*.quantity.max' => 'Jumlah item terlalu besar',
            'items.*.product_unit_id.integer' => 'Satuan item tidak valid',
        ];
    }
}
