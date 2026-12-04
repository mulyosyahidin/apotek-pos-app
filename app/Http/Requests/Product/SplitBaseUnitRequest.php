<?php

namespace App\Http\Requests\Product;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Split a product's base unit into a smaller, active unit, e.g. Strip into
 * 10 Tablet. Whether the unit is free for the product is checked when
 * splitting.
 */
class SplitBaseUnitRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->where('is_active', true)],
            'factor' => 'required|integer|min:2|max:10000',
            'general_sell_price' => 'required|numeric|gt:0|max:9999999999999',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'unit_id.required' => 'Pilih satuan dasar baru',
            'unit_id.exists' => 'Satuan tidak ditemukan atau nonaktif',
            'factor.required' => 'Isi tidak boleh kosong',
            'factor.integer' => 'Isi harus berupa angka bulat',
            'factor.min' => 'Isi minimal 2',
            'factor.max' => 'Isi maksimal 10.000',
            'general_sell_price.required' => 'Harga jual umum tidak boleh kosong',
            'general_sell_price.numeric' => 'Harga jual umum harus berupa angka',
            'general_sell_price.gt' => 'Harga jual umum harus lebih dari 0',
        ];
    }
}
