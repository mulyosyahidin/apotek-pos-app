<?php

namespace App\Http\Controllers;

use App\Enums\ProductStatus;
use App\Enums\StockTransactionType;
use App\Models\Product;
use App\Models\Product_stock_history;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashierController extends Controller
{
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:32',
            'phone_number' => 'nullable|max:16',
            'customer_type' => 'required|string|in:general,medical',
            'payment_type' => 'required|string|in:paid-off',
            'items' => 'required|array',
            'items.*.id' => 'required|integer|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1',
        ], [
            'name.required' => 'Nama pelanggan tidak boleh kosong',
            'name.string' => 'Nama pelanggan harus berupa teks',
            'name.max' => 'Nama pelanggan maksimal 32 karakter',

            'phone_number.max' => 'Nomor telepon maksimal 16 karakter',

            'customer_type.required' => 'Tipe pelanggan tidak boleh kosong',
            'customer_type.string' => 'Tipe pelanggan harus berupa teks',
            'customer_type.in' => 'Tipe pelanggan harus salah satu dari: general, medical',

            'payment_type.required' => 'Tipe pembayaran tidak boleh kosong',
            'payment_type.string' => 'Tipe pembayaran harus berupa teks',
            'payment_type.in' => 'Tipe pembayaran harus "paid-off"',

            'items.required' => 'Daftar item tidak boleh kosong',
            'items.array' => 'Format items harus berupa array',

            'items.*.id.required' => 'ID produk pada setiap item tidak boleh kosong',
            'items.*.id.integer' => 'ID produk harus berupa angka',
            'items.*.id.exists' => 'Produk dengan ID tersebut tidak ditemukan',

            'items.*.quantity.required' => 'Jumlah item tidak boleh kosong',
            'items.*.quantity.integer' => 'Jumlah item harus berupa angka',
            'items.*.quantity.min' => 'Jumlah item minimal 1',
        ]);

        // Merge repeated lines of the same product so the stock check sees the total quantity.
        $quantities = collect($request->items)
            ->groupBy('id')
            ->map(fn ($rows) => (int) $rows->sum('quantity'));

        $user = $request->user();
        $customerType = $request->customer_type;

        // One DB transaction with row locks: either the whole sale is saved or nothing is,
        // and two cashiers cannot sell the same stock at the same time.
        $failure = DB::transaction(function () use ($request, $quantities, $user, $customerType) {
            $products = Product::whereIn('id', $quantities->keys())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($quantities as $productId => $quantity) {
                $product = $products->get($productId);

                if (! $product) {
                    return 'Produk dengan ID '.$productId.' tidak ditemukan atau sudah dihapus.';
                }

                // Expired products may still be sold (the stored date can be out of date);
                // the cashier page warns about them instead.
                if ($product->status !== ProductStatus::ACTIVE->value) {
                    return 'Produk '.$product->name.' sedang nonaktif dan tidak bisa dijual.';
                }

                if ($product->stock < $quantity) {
                    return 'Stok produk '.$product->name.' tidak mencukupi. Stok saat ini: '.$product->stock;
                }
            }

            $priceOf = fn (Product $product) => $customerType === 'general'
                ? $product->general_sell_price
                : $product->medical_sell_price;

            $totalPrice = 0;
            foreach ($quantities as $productId => $quantity) {
                $totalPrice += $quantity * $priceOf($products[$productId]);
            }

            $transaction = Transaction::create([
                'user_id' => $user->id,
                'date' => now(),
                'customer_name' => $request->name,
                'customer_phone_number' => $request->phone_number,
                'total_price' => $totalPrice,
                'total_items' => $quantities->sum(),
                'payment_type' => $request->payment_type,
                'customer_type' => $customerType,
            ]);

            foreach ($quantities as $productId => $quantity) {
                $product = $products[$productId];

                $transaction->items()->create([
                    'product_id' => $product->id,
                    'price' => $priceOf($product),
                    'quantity' => $quantity,
                    'unit' => $product->unit,
                ]);

                $beforeStock = $product->stock;
                $afterStock = $beforeStock - $quantity;

                $product->update(['stock' => $afterStock]);

                Product_stock_history::create([
                    'user_id' => $user->id,
                    'product_id' => $product->id,
                    'transaction_type' => StockTransactionType::SALE->value,
                    'action_id' => $transaction->id,
                    'stock_before' => $beforeStock,
                    'stock_after' => $afterStock,
                    // Same rule everywhere: after - before, so a sale is negative.
                    'stock_change' => $afterStock - $beforeStock,
                    'description' => 'User '.$user->name.' melakukan penjualan',
                ]);
            }

            return null;
        });

        if ($failure) {
            // A validation error (not a flash message) so the page's onError runs
            // instead of onSuccess, and the cart is kept for the cashier to fix.
            throw ValidationException::withMessages(['items' => $failure]);
        }

        return redirect()->back()->with('success', 'Berhasil menambah transaksi');
    }
}
