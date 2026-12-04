<?php

namespace App\Http\Controllers\API;

use App\Enums\ProductStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Product\CheckProductAvailabilityRequest;
use App\Http\Requests\Product\SearchProductRequest;
use App\Models\CustomerType;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Services\StockOpnameSalesGuard;

class ProductController extends Controller
{
    public function search(SearchProductRequest $request)
    {
        $search = $request->input('search');

        if (! $search) {
            return response()->json([]);
        }

        $customerTypes = CustomerType::active()->get();
        $isAdmin = $request->user()->role === UserRole::ADMIN;

        // The goods receipt form (admin only) also lists inactive products, since
        // stock can only be added through a receipt; the cashier never sees them.
        $includeInactive = $isAdmin && $request->boolean('include_inactive');

        $products = Product::where('name', 'like', "$search%")
            ->when(! $includeInactive, fn ($query) => $query->where('status', ProductStatus::ACTIVE->value))
            ->with([
                'prices',
                'unit:id,name',
                'shelves:id,name',
                'packages' => fn ($query) => $query->where('is_active', true)->with('unit:id,name', 'prices'),
            ])
            ->select(['id', 'name', 'unit_id', 'status', 'general_sell_price', 'purchase_price', 'stock', 'expire_date'])
            ->orderBy('name')
            ->limit(25)
            ->get();

        // sell_prices: { customer_type_id: price } for every active type, with the
        // fallback to the general price already applied, so the cashier page
        // shows exactly the price the server will charge.
        return response()->json($products->map(fn (Product $product) => [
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
        ]));
    }

    /**
     * Check, against the live stock, whether a quantity of a product can be sold.
     * The cashier page calls this before adding a product to the cart, passing the
     * total quantity of that product in the cart (existing + new).
     */
    public function availability(CheckProductAvailabilityRequest $request, Product $product, StockOpnameSalesGuard $opnameGuard)
    {
        $quantity = (int) $request->input('quantity');

        if ($product->status !== ProductStatus::ACTIVE->value) {
            return response()->json([
                'available' => false,
                'reason' => 'inactive',
                'stock' => $product->stock,
                'message' => 'Produk '.$product->name.' sedang nonaktif dan tidak bisa dijual.',
            ]);
        }

        if ($blocked = $opnameGuard->blockedMessage([$product->id])) {
            return response()->json([
                'available' => false,
                'reason' => 'stock_opname',
                'stock' => $product->stock,
                'message' => $blocked,
            ]);
        }

        if ($product->stock < $quantity) {
            return response()->json([
                'available' => false,
                'reason' => 'insufficient_stock',
                'stock' => $product->stock,
                'message' => 'Stok '.$product->name.' saat ini hanya '.$product->stock.' '.$product->unit?->name.'.',
            ]);
        }

        return response()->json([
            'available' => true,
            'stock' => $product->stock,
        ]);
    }
}
