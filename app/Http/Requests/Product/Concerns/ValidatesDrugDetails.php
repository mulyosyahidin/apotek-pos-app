<?php

namespace App\Http\Requests\Product\Concerns;

use App\Enums\ProductType;
use App\Models\Product;
use Illuminate\Validation\Rule;

/**
 * Rules and messages of the drug details of the product form: drug class
 * (golongan obat) and drug category (kategori obat). Both are optional and
 * only for products of type "obat".
 */
trait ValidatesDrugDetails
{
    /**
     * A new choice must be active. On update the product's current value is
     * accepted even if it has been deactivated since, so the product can
     * still be saved.
     *
     * @return array<string, mixed>
     */
    protected function drugDetailRules(?Product $product = null): array
    {
        $rule = fn (string $field, string $table) => [
            'nullable',
            'integer',
            'prohibited_unless:type,'.ProductType::OBAT->value,
            $product !== null && (int) $this->input($field) === (int) $product->getAttribute($field)
                ? Rule::exists($table, 'id')
                : Rule::exists($table, 'id')->where('is_active', true),
        ];

        return [
            'drug_class_id' => $rule('drug_class_id', 'drug_classes'),
            'drug_category_id' => $rule('drug_category_id', 'drug_categories'),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function drugDetailMessages(): array
    {
        return [
            'drug_class_id.integer' => 'Golongan obat tidak valid',
            'drug_class_id.prohibited_unless' => 'Golongan obat hanya untuk produk berjenis obat',
            'drug_class_id.exists' => 'Golongan obat tidak ditemukan atau sudah nonaktif',

            'drug_category_id.integer' => 'Kategori obat tidak valid',
            'drug_category_id.prohibited_unless' => 'Kategori obat hanya untuk produk berjenis obat',
            'drug_category_id.exists' => 'Kategori obat tidak ditemukan atau sudah nonaktif',
        ];
    }
}
