<?php

namespace App\Http\Requests\ProductGroup;

use App\Enums\ProductGroupCategory;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProductGroupRequest extends FormRequest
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
            'name' => 'required|string|max:64',
            'category' => 'nullable|string|in:'.implode(',', ProductGroupCategory::values()),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama grup produk tidak boleh kosong',
            'name.string' => 'Nama grup produk harus berupa teks',
            'name.max' => 'Nama grup produk maksimal 64 karakter',

            'category.string' => 'Kategori harus berupa teks',
            'category.in' => 'Kategori yang dipilih tidak valid',
        ];
    }
}
