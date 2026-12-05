<?php

namespace App\Services;

use App\Enums\PurchaseOrderStatus;
use App\Enums\StockEventStatus;
use App\Enums\StockTransactionType;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductStockHistory;
use App\Models\PurchaseOrder;
use App\Models\StockEvent;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Splits a product's base unit into a smaller one, e.g. from Strip to Tablet
 * with 1 Strip = 10 Tablet. Everything counted in the base unit is rescaled:
 * batch and product stock are multiplied, batch and product purchase prices
 * divided, and package factors multiplied. The old base unit becomes a
 * package with the old sell prices; the new base unit gets its own.
 *
 * Past sales, receipts and stock history keep the units they were made in.
 */
class BaseUnitSplitService
{
    public function __construct(private ProductStockService $stock) {}

    /**
     * @throws ValidationException
     */
    public function split(Product $product, Unit $unit, int $factor, float|int|string $sellPrice, User $user): void
    {
        DB::transaction(function () use ($product, $unit, $factor, $sellPrice, $user) {
            $product = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
            $product->load('unit:id,name', 'packages', 'prices');
            $oldUnit = $product->unit;

            if ($unit->id === $product->unit_id || $product->packages->contains('unit_id', $unit->id)) {
                throw ValidationException::withMessages(['unit_id' => 'Pilih satuan yang belum dipakai produk ini.']);
            }

            // A line of an open event counts in the old base unit; rescaling
            // under it would change what it means.
            if ($open = $this->openEventNumbers($product)) {
                throw ValidationException::withMessages([
                    'unit_id' => 'Produk ini masih ada di '.implode(', ', $open).' yang belum selesai. Selesaikan atau batalkan dulu.',
                ]);
            }

            $batches = ProductBatch::where('product_id', $product->id)->lockForUpdate()->get();
            $stockBefore = (int) $batches->sum('stock');

            if ($stockBefore * $factor > Product::MAX_STOCK) {
                throw ValidationException::withMessages([
                    'factor' => 'Stok akan menjadi '.number_format($stockBefore * $factor, 0, ',', '.').' '.$unit->name.', melebihi batas '.number_format(Product::MAX_STOCK, 0, ',', '.').'.',
                ]);
            }

            foreach ($batches as $batch) {
                $batch->update([
                    'stock' => $batch->stock * $factor,
                    'purchase_price' => round((float) $batch->purchase_price / $factor, 2),
                ]);
            }

            // The packages hold the same goods, now counted in more units.
            foreach ($product->packages as $package) {
                $package->update(['factor' => $package->factor * $factor]);
            }

            // The old base unit becomes a package with the old prices.
            $oldBase = $product->packages()->create([
                'unit_id' => $oldUnit->id,
                'factor' => $factor,
                'general_sell_price' => $product->general_sell_price,
                'is_active' => true,
            ]);

            foreach ($product->prices as $price) {
                $oldBase->prices()->create([
                    'customer_type_id' => $price->customer_type_id,
                    'price' => $price->price,
                ]);
            }

            // The new base unit follows its general price for every type
            // until prices of its own are set.
            $product->prices()->delete();

            $product->unit_id = $unit->id;
            $product->purchase_price = round((float) $product->purchase_price / $factor, 2);
            $product->general_sell_price = $sellPrice;
            $this->stock->refresh($product);

            ProductStockHistory::create([
                'user_id' => $user->id,
                'product_id' => $product->id,
                'transaction_type' => StockTransactionType::STOCK_UPDATE->value,
                'action_id' => null,
                'stock_before' => $stockBefore,
                'stock_after' => $product->stock,
                'stock_change' => $product->stock - $stockBefore,
                'description' => 'Pecah satuan dasar: 1 '.$oldUnit->name.' = '.number_format($factor, 0, ',', '.').' '.$unit->name
                    .' (stok '.number_format($stockBefore, 0, ',', '.').' '.$oldUnit->name.' menjadi '.number_format($product->stock, 0, ',', '.').' '.$unit->name.')'
                    .' oleh '.$user->name,
            ]);
        });
    }

    /**
     * The numbers of the open events (receipt, stock out, opname) and purchase
     * orders with a line of the product.
     *
     * @return list<string>
     */
    public function openEventNumbers(Product $product): array
    {
        $open = [
            StockEventStatus::DRAFT->value,
            StockEventStatus::WAITING_APPROVAL->value,
            StockEventStatus::IN_REVIEW->value,
        ];

        $events = StockEvent::whereIn('status', $open)
            ->where(fn ($query) => $query
                ->whereHas('items', fn ($query) => $query->where('product_id', $product->id))
                ->orWhereHas('opnameItems', fn ($query) => $query->where('product_id', $product->id)))
            ->orderBy('id')
            ->pluck('number')
            ->all();

        // An open purchase order's line counts in the old base unit too, and
        // goods still to come are received against it.
        $orders = PurchaseOrder::whereIn('status', PurchaseOrderStatus::openValues())
            ->whereHas('items', fn ($query) => $query->where('product_id', $product->id))
            ->orderBy('id')
            ->get(['id', 'number'])
            ->map(fn (PurchaseOrder $order) => $order->displayNumber())
            ->all();

        return [...$events, ...$orders];
    }
}
