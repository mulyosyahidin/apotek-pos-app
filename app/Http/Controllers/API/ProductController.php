<?php

namespace App\Http\Controllers\API;

use App\Enums\ProductStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Product\CheckProductAvailabilityRequest;
use App\Http\Requests\Product\SearchProductRequest;
use App\Models\Product;
use App\Services\ProductSearchData;
use App\Services\StockOpnameSalesGuard;

class ProductController extends Controller
{
    public function search(SearchProductRequest $request)
    {
        $search = $request->input('search');

        if (! $search) {
            return response()->json([]);
        }

        $customerTypes = ProductSearchData::customerTypes();
        $isAdmin = $request->user()->role === UserRole::ADMIN;

        // The goods receipt form (admin only) also lists inactive products, since
        // stock can only be added through a receipt; the cashier never sees them.
        $includeInactive = $isAdmin && $request->boolean('include_inactive');

        $products = Product::where('name', 'like', "$search%")
            ->when(! $includeInactive, fn ($query) => $query->where('status', ProductStatus::ACTIVE->value))
            ->with(ProductSearchData::relations())
            ->select(['id', 'name', 'unit_id', 'status', 'general_sell_price', 'purchase_price', 'stock', 'expire_date'])
            ->orderBy('name')
            ->limit(25)
            ->get();

        return response()->json($products->map(fn (Product $product) => ProductSearchData::make($product, $customerTypes, $isAdmin)));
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
