<?php

namespace App\Http\Controllers\API;

use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function search(Request $request)
    {
        $request->validate([
            'search' => 'nullable|string|min:1|max:100',
        ]);

        $search = $request->input('search');

        if (! $search) {
            return response()->json([]);
        }

        $productGroups = Product::where('name', 'like', "$search%")
            ->where('status', ProductStatus::ACTIVE->value)
            ->select(['id', 'name', 'unit', 'general_sell_price', 'medical_sell_price', 'stock', 'expire_date'])
            ->orderBy('name')
            ->limit(25)
            ->get();

        return response()->json($productGroups);
    }

    /**
     * Check, against the live stock, whether a quantity of a product can be sold.
     * The cashier page calls this before adding a product to the cart, passing the
     * total quantity of that product in the cart (existing + new).
     */
    public function availability(Request $request, Product $product)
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
