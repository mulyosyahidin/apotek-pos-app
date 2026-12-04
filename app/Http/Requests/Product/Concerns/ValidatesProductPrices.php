<?php

namespace App\Http\Requests\Product\Concerns;

use App\Models\CustomerType;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;

/**
 * Rules and messages of the dynamic price rows of the product form.
 */
trait ValidatesProductPrices
{
    /** @var Collection<int, CustomerType>|null */
    private ?Collection $priceCustomerTypes = null;

    /**
     * The customer types the rows were validated against; the controller
     * saves the prices for exactly these.
     *
     * @return Collection<int, CustomerType>
     */
    public function priceCustomerTypes(): Collection
    {
        return $this->priceCustomerTypes ??= CustomerType::withOwnPrice();
    }

    /**
     * prices is a list of rows { customer_type_id, price } from the dynamic
     * price form: one row per customer type that has its own price. A type
     * without a row is sold at the general price.
     *
     * @return array<string, mixed>
     */
    protected function priceRules(): array
    {
        return [
            'prices' => 'nullable|array',
            'prices.*.customer_type_id' => ['required', 'integer', 'distinct', Rule::in($this->priceCustomerTypes()->pluck('id')->all())],
            // A sell price of 0 would give the product away, so it is refused.
            'prices.*.price' => 'required|numeric|gt:0',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function priceMessages(): array
    {
        return [
            'prices.array' => 'Format harga jual tidak valid',
            'prices.*.customer_type_id.required' => 'Pilih tipe pembeli',
            'prices.*.customer_type_id.integer' => 'Tipe pembeli tidak valid',
            'prices.*.customer_type_id.distinct' => 'Tipe pembeli ini sudah dipilih di baris lain',
            'prices.*.customer_type_id.in' => 'Tipe pembeli tidak dikenal atau sudah nonaktif. Muat ulang halaman lalu isi harga lagi.',
            'prices.*.price.required' => 'Harga tidak boleh kosong',
            'prices.*.price.numeric' => 'Harga harus berupa angka',
            'prices.*.price.gt' => 'Harga harus lebih dari 0',
        ];
    }
}
