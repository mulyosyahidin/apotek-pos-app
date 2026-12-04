<?php

namespace App\Http\Controllers;

use App\Enums\ProductStatus;
use App\Enums\StockTransactionType;
use App\Http\Requests\Cashier\StoreSaleRequest;
use App\Models\CustomerType;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductStockHistory;
use App\Models\Transaction;
use App\Services\ProductStockService;
use App\Services\StockOpnameSalesGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashierController extends Controller
{
    public function store(StoreSaleRequest $request)
    {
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
                ->with(['unit:id,name', 'prices' => fn ($query) => $query->where('customer_type_id', $customerType->id)])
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
                    // The name is copied so renaming the unit later does not change this sale.
                    'unit' => $product->unit->name,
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

                ProductStockHistory::create([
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
