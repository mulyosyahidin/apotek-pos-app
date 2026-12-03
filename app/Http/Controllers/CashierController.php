<?php

namespace App\Http\Controllers;

use App\Enums\ProductStatus;
use App\Enums\StockTransactionType;
use App\Models\CustomerType;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Product_stock_history;
use App\Models\Transaction;
use App\Services\ProductStockService;
use App\Services\StockOpnameSalesGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CashierController extends Controller
{
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:32',
            'phone_number' => 'nullable|max:16',
            'customer_type_id' => [
                'required',
                'integer',
                Rule::exists('customer_types', 'id')->where('is_active', true),
            ],
            'payment_type' => 'required|string|in:paid-off',
            // Optional: a sale sent without it is recorded with the default method.
            'payment_method_id' => [
                'nullable',
                'integer',
                Rule::exists('payment_methods', 'id')->where('is_active', true),
            ],
            // Optional: a sale sent without it is recorded as exact payment.
            'paid_amount' => 'nullable|numeric|min:0',
            'items' => 'required|array',
            'items.*.id' => 'required|integer|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1',
        ], [
            'name.required' => 'Nama pelanggan tidak boleh kosong',
            'name.string' => 'Nama pelanggan harus berupa teks',
            'name.max' => 'Nama pelanggan maksimal 32 karakter',

            'phone_number.max' => 'Nomor telepon maksimal 16 karakter',

            'customer_type_id.required' => 'Tipe pembeli tidak boleh kosong',
            'customer_type_id.integer' => 'Tipe pembeli tidak valid',
            'customer_type_id.exists' => 'Tipe pembeli tidak ditemukan atau sudah nonaktif',

            'payment_type.required' => 'Tipe pembayaran tidak boleh kosong',
            'payment_type.string' => 'Tipe pembayaran harus berupa teks',
            'payment_type.in' => 'Tipe pembayaran harus "paid-off"',

            'payment_method_id.integer' => 'Metode pembayaran tidak valid',
            'payment_method_id.exists' => 'Metode pembayaran tidak ditemukan atau sudah nonaktif',

            'paid_amount.numeric' => 'Uang bayar harus berupa angka',
            'paid_amount.min' => 'Uang bayar tidak boleh negatif',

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
        $customerType = CustomerType::findOrFail($request->integer('customer_type_id'));
        $paymentMethod = $request->filled('payment_method_id')
            ? PaymentMethod::findOrFail($request->integer('payment_method_id'))
            : PaymentMethod::default();

        // One DB transaction with row locks: either the whole sale is saved or nothing is,
        // and two cashiers cannot sell the same stock at the same time.
        $stock = app(ProductStockService::class);
        $opnameGuard = app(StockOpnameSalesGuard::class);

        $failure = DB::transaction(function () use ($request, $quantities, $user, $customerType, $paymentMethod, $stock, $opnameGuard) {
            $products = Product::whereIn('id', $quantities->keys())
                ->with(['prices' => fn ($query) => $query->where('customer_type_id', $customerType->id)])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            // An open stock opname may hold back these products (or every sale).
            if ($blocked = $opnameGuard->blockedMessage($quantities->keys())) {
                return $blocked;
            }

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

            // The type's own price, or the general price when the product has none.
            $priceOf = fn (Product $product) => $product->sellPriceFor($customerType);

            $totalPrice = 0;
            foreach ($quantities as $productId => $quantity) {
                $totalPrice += $quantity * $priceOf($products[$productId]);
            }

            // The sale is recorded as paid off, so the cash must cover the
            // total computed here (not the one the page showed). A method
            // without change (QRIS, transfer, card) is always the exact total.
            $paidAmount = $paymentMethod->gives_change && $request->filled('paid_amount')
                ? (float) $request->input('paid_amount')
                : $totalPrice;

            if ($paidAmount < $totalPrice) {
                return 'Uang bayar kurang dari total belanja (Rp '.number_format($totalPrice, 0, ',', '.').').';
            }

            $transaction = Transaction::create([
                'user_id' => $user->id,
                'date' => now(),
                'customer_name' => $request->name,
                'customer_phone_number' => $request->phone_number,
                'total_price' => $totalPrice,
                'total_items' => $quantities->sum(),
                'paid_amount' => $paidAmount,
                'change_amount' => $paidAmount - $totalPrice,
                'payment_type' => $request->payment_type,
                // The name is copied so renaming the method later does not change this sale.
                'payment_method_id' => $paymentMethod->id,
                'payment_method_name' => $paymentMethod->name,
                // The name is copied so renaming the type later does not change this sale.
                'customer_type_id' => $customerType->id,
                'customer_type_name' => $customerType->name,
            ]);

            // The online receipt link printed on the receipt.
            $transaction->ensurePublicCode();

            foreach ($quantities as $productId => $quantity) {
                $product = $products[$productId];

                $item = $transaction->items()->create([
                    'product_id' => $product->id,
                    'price' => $priceOf($product),
                    'quantity' => $quantity,
                    'unit' => $product->unit,
                ]);

                $beforeStock = $product->stock;

                // First-expired-first-out: take the stock from the batches that expire first.
                $used = $stock->deduct($product, $quantity);

                if ($used === null) {
                    // The batches hold less than the product stock said; throwing rolls the whole sale back.
                    throw ValidationException::withMessages([
                        'items' => 'Stok batch produk '.$product->name.' tidak mencukupi.',
                    ]);
                }

                foreach ($used as $line) {
                    $item->batches()->create([
                        'product_batch_id' => $line['batch']->id,
                        'quantity' => $line['quantity'],
                        'purchase_price' => $line['batch']->purchase_price,
                    ]);
                }

                $afterStock = $product->stock;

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
