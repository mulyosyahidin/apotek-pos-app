<?php

namespace App\Http\Requests\Product\Concerns;

use App\Models\Product;
use Closure;
use Illuminate\Validation\Rule;

/**
 * The packages (kemasan) of the product form: a list of rows { id, unit_id,
 * factor, general_sell_price, is_active, prices: [{ customer_type_id, price }] }.
 * Uses ValidatesProductPrices for the customer types a price may be for.
 */
trait ValidatesPackages
{
    /** Packages a product may have. */
    public const MAX_PACKAGES = 10;

    /**
     * A new package's unit must be active. On update the units of the
     * product's packages are accepted even if deactivated since, and a row
     * id must be one of its packages.
     *
     * @return array<string, mixed>
     */
    protected function packageRules(?Product $product = null): array
    {
        $packages = $product?->packages()->get(['id', 'unit_id']);
        $currentUnitIds = $packages?->pluck('unit_id')->all() ?? [];

        return [
            'packages' => 'nullable|array|max:'.self::MAX_PACKAGES,
            'packages.*.id' => $product === null
                ? 'prohibited'
                : ['nullable', 'integer', 'distinct', Rule::in($packages?->pluck('id')->all() ?? [])],
            'packages.*.unit_id' => [
                'required',
                'integer',
                'distinct',
                'different:unit_id',
                Rule::exists('units', 'id')->where(
                    fn ($query) => $query->where('is_active', true)->orWhereIn('id', $currentUnitIds),
                ),
            ],
            'packages.*.factor' => 'required|integer|distinct|min:2|max:'.Product::MAX_STOCK,
            // A sell price of 0 would give the package away, so it is refused.
            'packages.*.general_sell_price' => 'required|numeric|gt:0',
            'packages.*.is_active' => 'required|boolean',
            'packages.*.prices' => [
                'nullable',
                'array',
                // Each customer type once per package.
                function (string $attribute, mixed $value, Closure $fail) {
                    $typeIds = array_column(is_array($value) ? $value : [], 'customer_type_id');

                    if (count($typeIds) !== count(array_unique($typeIds))) {
                        $fail('Tipe pembeli dipilih lebih dari sekali di kemasan yang sama.');
                    }
                },
            ],
            'packages.*.prices.*.customer_type_id' => ['required', 'integer', Rule::in($this->priceCustomerTypes()->pluck('id')->all())],
            'packages.*.prices.*.price' => 'required|numeric|gt:0',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function packageMessages(): array
    {
        return [
            'packages.array' => 'Format kemasan tidak valid',
            'packages.max' => 'Kemasan maksimal '.self::MAX_PACKAGES,
            'packages.*.id.prohibited' => 'Kemasan tidak valid',
            'packages.*.id.integer' => 'Kemasan tidak valid',
            'packages.*.id.distinct' => 'Kemasan tidak valid',
            'packages.*.id.in' => 'Kemasan tidak ditemukan. Muat ulang halaman lalu coba lagi.',
            'packages.*.unit_id.required' => 'Pilih satuan kemasan',
            'packages.*.unit_id.integer' => 'Satuan kemasan tidak valid',
            'packages.*.unit_id.distinct' => 'Satuan ini sudah dipakai kemasan lain',
            'packages.*.unit_id.different' => 'Satuan kemasan tidak boleh sama dengan satuan dasar',
            'packages.*.unit_id.exists' => 'Satuan kemasan tidak ditemukan atau sudah nonaktif',
            'packages.*.factor.required' => 'Isi kemasan tidak boleh kosong',
            'packages.*.factor.integer' => 'Isi kemasan harus berupa angka bulat',
            'packages.*.factor.distinct' => 'Isi kemasan ini sama dengan kemasan lain',
            'packages.*.factor.min' => 'Isi kemasan minimal 2 satuan dasar',
            'packages.*.factor.max' => 'Isi kemasan terlalu besar',
            'packages.*.general_sell_price.required' => 'Harga jual kemasan tidak boleh kosong',
            'packages.*.general_sell_price.numeric' => 'Harga jual kemasan harus berupa angka',
            'packages.*.general_sell_price.gt' => 'Harga jual kemasan harus lebih dari 0',
            'packages.*.is_active.required' => 'Status kemasan tidak boleh kosong',
            'packages.*.is_active.boolean' => 'Status kemasan tidak valid',
            'packages.*.prices.array' => 'Format harga kemasan tidak valid',
            'packages.*.prices.*.customer_type_id.required' => 'Pilih tipe pembeli',
            'packages.*.prices.*.customer_type_id.integer' => 'Tipe pembeli tidak valid',
            'packages.*.prices.*.customer_type_id.in' => 'Tipe pembeli tidak dikenal atau sudah nonaktif. Muat ulang halaman lalu isi harga lagi.',
            'packages.*.prices.*.price.required' => 'Harga tidak boleh kosong',
            'packages.*.prices.*.price.numeric' => 'Harga harus berupa angka',
            'packages.*.prices.*.price.gt' => 'Harga harus lebih dari 0',
        ];
    }
}
