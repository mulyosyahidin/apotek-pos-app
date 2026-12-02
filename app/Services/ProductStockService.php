<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductBatch;
use Illuminate\Support\Collection;

/**
 * Stock lives in product_batches; products.stock is the sum of a product's
 * batches and products.expire_date the nearest expiry among batches that
 * still have stock. Call these inside a DB transaction.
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
            ->orderByRaw('CASE WHEN expire_date < ? THEN 1 ELSE 0 END', [today()->toDateString()])
            ->orderByRaw('expire_date IS NULL')
            ->orderBy('expire_date')
            ->orderBy('id')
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
     * Recompute the product's stock and nearest expiry from its batches.
     */
    public function refresh(Product $product): void
    {
        $batches = ProductBatch::where('product_id', $product->id);

        $product->stock = (int) (clone $batches)->sum('stock');

        $nearest = (clone $batches)->where('stock', '>', 0)->min('expire_date');
        if ($nearest !== null) {
            $product->expire_date = $nearest;
        }

        $product->save();
    }
}
