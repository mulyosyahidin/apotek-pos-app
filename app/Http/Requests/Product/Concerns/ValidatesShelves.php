<?php

namespace App\Http\Requests\Product\Concerns;

use App\Models\Product;
use Illuminate\Validation\Rule;

/**
 * The shelves (etalase) of the product form: optional, any number of them.
 */
trait ValidatesShelves
{
    /**
     * A new shelf must be active. On update the shelves the product is
     * already on are accepted even if deactivated since, so the product can
     * still be saved.
     *
     * @return array<string, mixed>
     */
    protected function shelfRules(?Product $product = null): array
    {
        $currentIds = $product?->shelves()->pluck('shelves.id')->all() ?? [];

        return [
            'shelf_ids' => 'nullable|array',
            'shelf_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('shelves', 'id')->where(
                    fn ($query) => $query->where('is_active', true)->orWhereIn('id', $currentIds),
                ),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function shelfMessages(): array
    {
        return [
            'shelf_ids.array' => 'Etalase tidak valid',
            'shelf_ids.*.integer' => 'Etalase tidak valid',
            'shelf_ids.*.distinct' => 'Etalase dipilih lebih dari sekali',
            'shelf_ids.*.exists' => 'Etalase tidak ditemukan atau sudah nonaktif',
        ];
    }
}
