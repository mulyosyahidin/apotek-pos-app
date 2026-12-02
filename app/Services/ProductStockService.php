<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductBatch;
use Illuminate\Support\Collection;

/**
 * Stock lives in product_batches; products.stock is the sum of a product's
 * batches and products.expire_date the expiry of the batch sold next (FEFO).
 * Call these inside a DB transaction.
 */
class ProductStockService
{
    /**
     * Take a quantity out of a product's batches, first-expired-first-out.
     * Batches that are already expired are used last, only when the
     * unexpired ones do not cover the quantity.
     *
     * @return Collection<int, array{batch: ProductBatch, quantity: int}>|null
     *                                                                         The batches used, or null when the batches hold less than the quantity (nothing is changed then).
     */
    public function deduct(Product $product, int $quantity): ?Collection
    {
        $batches = ProductBatch::where('product_id', $product->id)
            ->where('stock', '>', 0)
            ->fefo()
            ->lockForUpdate()
            ->get();

        if ($batches->sum('stock') < $quantity) {
            return null;
        }

        $used = collect();
        $remaining = $quantity;

        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }

            $take = min($remaining, (int) $batch->stock);
            $batch->update(['stock' => $batch->stock - $take]);
            $used->push(['batch' => $batch, 'quantity' => $take]);
            $remaining -= $take;
        }

        $this->refresh($product);

        return $used;
    }

    /**
     * Recompute the product's stock and expiry from its batches. The expiry is
     * that of the batch sold next (FEFO), so an expired batch still in stock
     * does not make the product look expired while fresher batches are sold
     * first; it only shows once the expired batch is all that is left. With
     * no stock at all, the last expiry is kept.
     */
    public function refresh(Product $product): void
    {
        $product->stock = (int) ProductBatch::where('product_id', $product->id)->sum('stock');

        $next = ProductBatch::where('product_id', $product->id)
            ->where('stock', '>', 0)
            ->fefo()
            ->first(['expire_date']);

        if ($next) {
            $product->expire_date = $next->expire_date;
        }

        $product->save();
    }
}
