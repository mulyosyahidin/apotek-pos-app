<?php

namespace App\Http\Requests\Product\Concerns;

/**
 * Messages of the optional drug class (golongan obat) of the product form.
 */
trait ValidatesDrugClass
{
    /**
     * @return array<string, string>
     */
    protected function drugClassMessages(): array
    {
        return [
            'drug_class_id.integer' => 'Golongan obat tidak valid',
            'drug_class_id.prohibited_unless' => 'Golongan obat hanya untuk produk berjenis obat',
            'drug_class_id.exists' => 'Golongan obat tidak ditemukan atau sudah nonaktif',
        ];
    }
}
