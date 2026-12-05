<?php

namespace App\Http\Requests\PurchaseOrder;

use App\Enums\UserRole;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A line of an order: the fields shared by adding and changing one.
 */
abstract class PurchaseOrderItemRequest extends FormRequest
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
        // Prices are the admin's: a cashier sends none (the line gets the
        // latest purchase price as its estimate).
        $isAdmin = $this->user()->role === UserRole::ADMIN;

        return [
            // A package of the product, or empty for its base unit; checked
            // against the product by the service.
            'product_unit_id' => 'nullable|integer',
            'quantity' => 'required|integer|min:1|max:'.Product::MAX_STOCK,
            'purchase_price' => $isAdmin ? 'nullable|numeric|min:0|max:9999999999999' : 'prohibited',
            'note' => 'nullable|string|max:255',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'product_id.required' => 'Pilih produk terlebih dahulu',
            'product_id.integer' => 'Produk tidak valid',
            'product_id.exists' => 'Produk tidak ditemukan',
            'product_unit_id.integer' => 'Satuan tidak valid',
            'quantity.required' => 'Jumlah tidak boleh kosong',
            'quantity.integer' => 'Jumlah harus berupa angka bulat',
            'quantity.min' => 'Jumlah minimal 1',
            'quantity.max' => 'Jumlah maksimal '.number_format(Product::MAX_STOCK, 0, ',', '.'),
            'purchase_price.prohibited' => 'Harga beli diisi oleh admin',
            'purchase_price.numeric' => 'Harga beli harus berupa angka',
            'purchase_price.min' => 'Harga beli minimal 0',
            'purchase_price.max' => 'Harga beli terlalu besar',
            'note.max' => 'Keterangan maksimal 255 karakter',
        ];
    }
}
