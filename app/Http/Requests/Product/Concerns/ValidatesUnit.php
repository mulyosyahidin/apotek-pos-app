<?php

namespace App\Http\Requests\Product\Concerns;

use App\Models\Product;
use Illuminate\Validation\Rule;

/**
 * The unit (satuan) of the product form: required, from the unit master data.
 */
trait ValidatesUnit
{
    /**
     * A new choice must be active. On update the product's current unit is
     * accepted even if it has been deactivated since, so the product can
     * still be saved.
     *
     * @return array<string, mixed>
     */
    protected function unitRules(?Product $product = null): array
    {
        return [
            'unit_id' => [
                'required',
                'integer',
                $product !== null && (int) $this->input('unit_id') === $product->unit_id
                    ? Rule::exists('units', 'id')
                    : Rule::exists('units', 'id')->where('is_active', true),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function unitMessages(): array
    {
        return [
            'unit_id.required' => 'Satuan produk tidak boleh kosong',
            'unit_id.integer' => 'Satuan produk tidak valid',
            'unit_id.exists' => 'Satuan produk tidak ditemukan atau sudah nonaktif',
        ];
    }
}
