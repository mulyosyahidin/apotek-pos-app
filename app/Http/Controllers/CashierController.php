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
        // One line per product and unit (null = the base unit); repeated lines merge.
        $lines = collect($request->items)
            ->groupBy(fn ($row) => $row['id'].'-'.($row['product_unit_id'] ?? 'base'))
            ->map(fn ($rows) => [
                'product_id' => (int) $rows->first()['id'],
                'product_unit_id' => filled($rows->first()['product_unit_id'] ?? null) ? (int) $rows->first()['product_unit_id'] : null,
                'quantity' => (int) $rows->sum('quantity'),
                'unit' => $rows->first()['unit'] ?? null,
            ])
            ->values();
        $productIds = $lines->pluck('product_id')->unique()->values();

        $user = $request->user();
        $customerType = CustomerType::findOrFail($request->integer('customer_type_id'));
        $paymentMethod = $request->filled('payment_method_id')
            ? PaymentMethod::findOrFail($request->integer('payment_method_id'))
            : PaymentMethod::default();

        // One DB transaction with row locks: either the whole sale is saved or nothing is,
        // and two cashiers cannot sell the same stock at the same time.
        $stock = app(ProductStockService::class);
        $opnameGuard = app(StockOpnameSalesGuard::class);

        $failure = DB::transaction(function () use ($request, $lines, $productIds, $user, $customerType, $paymentMethod, $stock, $opnameGuard) {
            $typePrices = fn ($query) => $query->where('customer_type_id', $customerType->id);
            $products = Product::whereIn('id', $productIds)
                ->with([
                    'unit:id,name',
                    'prices' => $typePrices,
                    'packages' => fn ($query) => $query->with(['unit:id,name', 'prices' => $typePrices]),
                ])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            // An open stock opname may hold back these products (or every sale).
            if ($blocked = $opnameGuard->blockedMessage($productIds)) {
                return $blocked;
            }

            // Each line with its product and package (null for the base unit).
            $saleLines = [];

            foreach ($lines as $line) {
                $product = $products->get($line['product_id']);

                if (! $product) {
                    return 'Produk dengan ID '.$line['product_id'].' tidak ditemukan atau sudah dihapus.';
                }

                $package = null;

                if ($line['product_unit_id'] !== null) {
                    $package = $product->packages->firstWhere('id', $line['product_unit_id']);

                    if (! $package || ! $package->is_active) {
                        return 'Kemasan produk '.$product->name.' tidak tersedia lagi. Hapus barisnya lalu tambahkan ulang.';
                    }
                } elseif ($line['unit'] !== null && $line['unit'] !== $product->unit->name) {
                    // The base unit was split since the line was added: its
                    // quantity would now mean another unit.
                    return 'Satuan dasar produk '.$product->name.' sekarang '.$product->unit->name.'. Hapus barisnya lalu tambahkan ulang.';
                }

                $saleLines[] = [
                    'product' => $product,
                    'package' => $package,
                    'quantity' => $line['quantity'],
                    'factor' => $package->factor ?? 1,
                ];
            }

            $saleLines = collect($saleLines);

            // Stock is counted in base units, over all lines of a product.
            $baseQuantities = $saleLines->groupBy(fn ($line) => $line['product']->id)
                ->map(fn ($productLines) => $productLines->sum(fn ($line) => $line['quantity'] * $line['factor']));

            foreach ($baseQuantities as $productId => $quantity) {
                $product = $products[$productId];

                // Expired products may still be sold (the stored date can be out of date);
                // the cashier page warns about them instead.
                if ($product->status !== ProductStatus::ACTIVE->value) {
                    return 'Produk '.$product->name.' sedang nonaktif dan tidak bisa dijual.';
                }

                if ($product->stock < $quantity) {
                    return 'Stok produk '.$product->name.' tidak mencukupi. Stok saat ini: '.$product->stock.' '.$product->unit->name.', dibutuhkan '.$quantity.' '.$product->unit->name.'.';
                }
            }

            // The type's own price, or the general price when it has none; a
            // package line uses the package's prices.
            $priceOf = fn (array $line) => $line['package'] !== null
                ? $line['package']->sellPriceFor($customerType)
                : $line['product']->sellPriceFor($customerType);

            $totalPrice = $saleLines->sum(fn ($line) => $line['quantity'] * $priceOf($line));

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
                'total_items' => $saleLines->sum('quantity'),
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

            foreach ($saleLines as $line) {
                $product = $line['product'];

                $item = $transaction->items()->create([
                    'product_id' => $product->id,
                    'price' => $priceOf($line),
                    'quantity' => $line['quantity'],
                    // The unit name and its content are copied, so changing the
                    // unit or package later does not change this sale.
                    'unit' => ($line['package']->unit ?? $product->unit)->name,
                    'unit_factor' => $line['factor'],
                ]);

                $beforeStock = $product->stock;

                // First-expired-first-out: take the stock, in base units, from
                // the batches that expire first.
                $used = $stock->deduct($product, $line['quantity'] * $line['factor']);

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
