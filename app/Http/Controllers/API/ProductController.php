<?php

namespace App\Http\Controllers\API;

use App\Enums\ProductStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\CustomerType;
use App\Models\Product;
use App\Services\StockOpnameSalesGuard;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function search(Request $request)
    {
        $request->validate([
            'search' => 'nullable|string|min:1|max:100',
            'include_inactive' => 'nullable|boolean',
        ]);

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
            ->with('prices')
            ->select(['id', 'name', 'unit', 'status', 'general_sell_price', 'purchase_price', 'stock', 'expire_date'])
            ->orderBy('name')
            ->limit(25)
            ->get();

        // sell_prices: { customer_type_id: price } for every active type, with the
        // fallback to the general price already applied, so the cashier page
        // shows exactly the price the server will charge.
        return response()->json($products->map(fn (Product $product) => [
            ...$product->only(['id', 'name', 'unit', 'status', 'general_sell_price', 'stock', 'expire_date']),
            // The purchase price is for admins only (the goods receipt form shows the last one).
            ...($isAdmin ? ['purchase_price' => $product->purchase_price] : []),
            // { customer_type_id: price } of the types with a price of their own
            // (the goods receipt form tells which types follow the general price).
            ...($isAdmin ? ['own_sell_prices' => (object) $product->prices->pluck('price', 'customer_type_id')->all()] : []),
            'sell_prices' => $customerTypes->mapWithKeys(
                fn (CustomerType $customerType) => [$customerType->id => $product->sellPriceFor($customerType)]
            ),
        ]));
    }

    /**
     * Check, against the live stock, whether a quantity of a product can be sold.
     * The cashier page calls this before adding a product to the cart, passing the
     * total quantity of that product in the cart (existing + new).
     */
    public function availability(Request $request, Product $product, StockOpnameSalesGuard $opnameGuard)
    {
        $request->validate([
            'quantity' => 'required|integer|min:1',
        ], [
            'quantity.required' => 'Jumlah tidak boleh kosong',
            'quantity.integer' => 'Jumlah harus berupa angka',
            'quantity.min' => 'Jumlah minimal 1',
        ]);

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
                'message' => 'Stok '.$product->name.' saat ini hanya '.$product->stock.'.',
            ]);
        }

        return response()->json([
            'available' => true,
            'stock' => $product->stock,
        ]);
    }
}
