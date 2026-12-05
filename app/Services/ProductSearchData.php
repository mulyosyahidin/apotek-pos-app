<?php

namespace App\Services;

use App\Models\CustomerType;
use App\Models\Product;
use App\Models\ProductUnit;
use Illuminate\Support\Collection;

/**
 * A product as the product picker (ProductSelect) gets it from the search,
 * also used to pick a product for the user from elsewhere (e.g. a line of a
 * purchase order in the goods receipt form).
 */
class ProductSearchData
{
    /**
     * The relations to load first, besides the product's own columns.
     *
     * @return array<int|string, mixed>
     */
    public static function relations(): array
    {
        return [
            'prices',
            'unit:id,name',
            'shelves:id,name',
            'packages' => fn ($query) => $query->where('is_active', true)->with('unit:id,name', 'prices'),
        ];
    }

    /**
     * The active customer types the prices are given for.
     *
     * @return Collection<int, CustomerType>
     */
    public static function customerTypes(): Collection
    {
        return CustomerType::active()->get();
    }

    /**
     * sell_prices: { customer_type_id: price } for every active type, with
     * the fallback to the general price already applied, so the cashier page
     * shows exactly the price the server will charge. Purchase prices are
     * for admins only.
     *
     * @param  Collection<int, CustomerType>  $customerTypes
     * @return array<string, mixed>
     */
    public static function make(Product $product, Collection $customerTypes, bool $isAdmin): array
    {
        return [
            ...$product->only(['id', 'name', 'status', 'general_sell_price', 'stock', 'expire_date']),
            'unit' => $product->unit->name,
            // Where the product is displayed, so the cashier can find it.
            'shelves' => $product->shelves->pluck('name')->all(),
            // The purchase price is for admins only (the goods receipt form shows the last one).
            ...($isAdmin ? ['purchase_price' => $product->purchase_price] : []),
            // { customer_type_id: price } of the types with a price of their own
            // (the goods receipt form tells which types follow the general price).
            ...($isAdmin ? ['own_sell_prices' => (object) $product->prices->pluck('price', 'customer_type_id')->all()] : []),
            'sell_prices' => $customerTypes->mapWithKeys(
                fn (CustomerType $customerType) => [$customerType->id => $product->sellPriceFor($customerType)]
            ),
            // The active packages it may also be sold in, smallest first, with
            // the same price fallback per customer type.
            'packages' => $product->packages->map(fn (ProductUnit $package) => [
                'id' => $package->id,
                'unit' => $package->unit->name,
                'factor' => $package->factor,
                'general_sell_price' => $package->general_sell_price,
                'sell_prices' => $customerTypes->mapWithKeys(
                    fn (CustomerType $customerType) => [$customerType->id => $package->sellPriceFor($customerType)]
                ),
            ])->values(),
        ];
    }
}
