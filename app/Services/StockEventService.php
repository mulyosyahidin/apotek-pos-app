<?php

namespace App\Services;

use App\Enums\StockEventStatus;
use App\Enums\StockTransactionType;
use App\Models\CustomerType;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductStockHistory;
use App\Models\PurchaseOrder;
use App\Models\StockEvent;
use App\Models\StockEventItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockEventService
{
    /** products.stock is an unsigned smallint. */
    public function __construct(
        private ProductStockService $stock,
        private PurchaseOrderProgress $orderProgress,
    ) {}

    /**
     * A cashier hands the receipt to an admin: it waits for approval, when the
     * admin fills in the purchase prices. Cashiers can no longer change it.
     *
     * @throws ValidationException
     */
    public function submitReceipt(StockEvent $event, User $user): void
    {
        DB::transaction(function () use ($event, $user) {
            $event = StockEvent::whereKey($event->id)->lockForUpdate()->firstOrFail();

            if (! $event->isDraft()) {
                throw ValidationException::withMessages(['event' => 'Penerimaan ini sudah diajukan, selesai, atau dibatalkan.']);
            }

            if (! $event->items()->exists()) {
                throw ValidationException::withMessages(['event' => 'Tambahkan minimal satu barang sebelum mengajukan penerimaan.']);
            }

            $event->update([
                'status' => StockEventStatus::WAITING_APPROVAL->value,
                'review_requested_at' => now(),
                'review_requested_by' => $user->id,
            ]);
        });
    }

    /**
     * Complete a goods receipt (an admin's draft, or a cashier's receipt
     * waiting for approval): every line is added to its batch (created when
     * the product has no batch with that number and expiry), the product's
     * stock, latest purchase price and, when the line has them, general sell
     * price and prices for other customer types are updated, and a stock
     * history row is written. All or nothing.
     *
     * $purchasePrices and $sellPrices ([item id => price]) are what the admin
     * entered when approving; they are saved on the lines first. Every line
     * must end up with a purchase price.
     *
     * @param  array<int|string, mixed>  $purchasePrices
     * @param  array<int|string, mixed>  $sellPrices
     *
     * @throws ValidationException
     */
    public function completeReceipt(StockEvent $event, User $user, array $purchasePrices = [], array $sellPrices = []): void
    {
        DB::transaction(function () use ($event, $user, $purchasePrices, $sellPrices) {
            $event = StockEvent::whereKey($event->id)->lockForUpdate()->firstOrFail();

            if (! $event->isOpen()) {
                throw ValidationException::withMessages(['event' => 'Event ini sudah selesai atau dibatalkan.']);
            }

            // The order it receives must still wait for goods; locked, so its
            // status is set from this receipt too.
            $order = $event->purchase_order_id
                ? PurchaseOrder::whereKey($event->purchase_order_id)->lockForUpdate()->first()
                : null;

            if ($order && ! $order->status->isAwaitingGoods()) {
                throw ValidationException::withMessages(['event' => 'Pemesanan '.$order->displayNumber().' sudah '.mb_strtolower($order->status->label())
                    .'. Lepaskan pemesanan di Data Penerimaan untuk menyelesaikan penerimaan ini.']);
            }

            $items = $event->items()->with('package.unit:id,name', 'product:id,name')->orderBy('product_id')->orderBy('id')->get();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['event' => 'Tambahkan minimal satu barang sebelum menyelesaikan penerimaan.']);
            }

            foreach ($items as $item) {
                $changes = [];

                if (array_key_exists($item->id, $purchasePrices)) {
                    $changes['purchase_price'] = $purchasePrices[$item->id];
                }

                if (array_key_exists($item->id, $sellPrices)) {
                    $changes['sell_price'] = $sellPrices[$item->id] === '' ? null : $sellPrices[$item->id];
                }

                // A line in a package counts with the package as it is now; a
                // package removed from the product since leaves it unknown.
                if ($item->package) {
                    $changes['unit'] = $item->package->unit->name;
                    $changes['unit_factor'] = $item->package->factor;
                } elseif ($item->unit_factor > 1) {
                    throw ValidationException::withMessages(['event' => 'Kemasan '.$item->unit.' produk '.$item->product?->name.' sudah dihapus dari produknya. Ubah satuan barisnya.']);
                }

                if ($changes) {
                    $item->update($changes);
                }
            }

            // A line's quantity and purchase price are per its unit; stock and
            // batch prices are per base unit.
            $baseQuantity = fn (StockEventItem $line): int => $line->quantity * $line->unit_factor;
            $basePrice = fn (StockEventItem $line): float => round((float) $line->purchase_price / $line->unit_factor, 2);

            $unpriced = $items->whereNull('purchase_price')->count();
            if ($unpriced > 0) {
                throw ValidationException::withMessages(['event' => 'Harga beli '.$unpriced.' barang belum diisi.']);
            }

            // Only the active non-default types: a line's price for a type
            // deactivated or deleted since then is skipped, as the receipt no
            // longer shows it. The default type's price is the general sell
            // price (the line's sell_price).
            $priceTypeIds = CustomerType::active()->where('is_default', false)->pluck('id')->all();

            foreach ($items->groupBy('product_id') as $productId => $lines) {
                $product = Product::withTrashed()->whereKey($productId)->lockForUpdate()->firstOrFail();

                if ($product->trashed()) {
                    throw ValidationException::withMessages(['event' => 'Produk '.$product->name.' sudah dihapus. Hapus barisnya dari penerimaan ini.']);
                }

                $stockBefore = (int) $product->stock;

                if ($stockBefore + $lines->sum($baseQuantity) > Product::MAX_STOCK) {
                    throw ValidationException::withMessages(['event' => 'Stok produk '.$product->name.' akan melebihi '.number_format(Product::MAX_STOCK, 0, ',', '.').' setelah penerimaan ini.']);
                }

                $newBatchLines = collect();

                foreach ($lines as $line) {
                    $batch = ProductBatch::where('product_id', $product->id)
                        ->where('batch_number', $line->batch_number)
                        ->when(
                            $line->expire_date === null,
                            fn ($query) => $query->whereNull('expire_date'),
                            fn ($query) => $query->where('expire_date', $line->expire_date),
                        )
                        ->lockForUpdate()
                        ->first();

                    if ($batch) {
                        // Newly received goods need their own return follow-up.
                        $batch->update([
                            'stock' => $batch->stock + $baseQuantity($line),
                            'purchase_price' => $basePrice($line),
                        ] + ProductBatch::NO_RETURN_FOLLOW_UP);
                    } else {
                        $batch = ProductBatch::create([
                            'product_id' => $product->id,
                            'batch_number' => $line->batch_number,
                            'expire_date' => $line->expire_date,
                            'stock' => $baseQuantity($line),
                            'purchase_price' => $basePrice($line),
                        ]);
                        $newBatchLines->push($line);
                    }

                    // Remember the batch, e.g. for a later return to the supplier.
                    $line->update(['product_batch_id' => $batch->id]);
                }

                // The batch and purchase price the product shows, whatever the order
                // of the lines: a newly received batch wins over a top-up of an old
                // one, and among those the highest purchase price (so margins are
                // never overstated); on a tie the later line.
                $main = ($newBatchLines->isNotEmpty() ? $newBatchLines : $lines)->reduce(
                    fn ($best, $line) => $best === null || $basePrice($line) >= $basePrice($best) ? $line : $best,
                );
                $product->batch_number = $main->batch_number;
                $product->purchase_price = $basePrice($main);

                $sellPrice = $lines->last(fn ($line) => $line->sell_price !== null)?->sell_price;
                if ($sellPrice !== null) {
                    $product->general_sell_price = $sellPrice;
                }

                // Per customer type, the price of the last line that has one.
                $typePrices = [];
                foreach ($lines as $line) {
                    foreach ($line->type_sell_prices ?? [] as $typeId => $price) {
                        if ($price !== null && $price !== '' && in_array((int) $typeId, $priceTypeIds, true)) {
                            $typePrices[(int) $typeId] = $price;
                        }
                    }
                }

                foreach ($typePrices as $typeId => $price) {
                    $product->prices()->updateOrCreate(
                        ['customer_type_id' => $typeId],
                        ['price' => $price],
                    );
                }

                $this->stock->refresh($product);

                if ($event->supplier_id) {
                    $product->suppliers()->syncWithoutDetaching([
                        $event->supplier_id => ['last_received_at' => $event->event_date],
                    ]);
                }

                ProductStockHistory::create([
                    'user_id' => $user->id,
                    'product_id' => $product->id,
                    'transaction_type' => StockTransactionType::STOCK_UPDATE->value,
                    'action_id' => $event->id,
                    'stock_before' => $stockBefore,
                    'stock_after' => $product->stock,
                    'stock_change' => $product->stock - $stockBefore,
                    'description' => 'Penerimaan barang '.$event->number
                        .($event->reference_number ? ' (faktur '.$event->reference_number.')' : '')
                        .' oleh '.$user->name,
                ]);
            }

            $event->update([
                'status' => StockEventStatus::COMPLETED->value,
                'draft_type' => null,
                'completed_at' => now(),
            ]);

            if ($order) {
                $this->orderProgress->refreshStatus($order);
            }
        });
    }

    /**
     * Cancel a draft (or a stock opname in review). Nothing was changed in
     * stock, so nothing is undone.
     *
     * @throws ValidationException
     */
    public function cancel(StockEvent $event): void
    {
        DB::transaction(function () use ($event) {
            $event = StockEvent::whereKey($event->id)->lockForUpdate()->firstOrFail();

            // A receipt waiting for approval or a stock opname in review can be
            // cancelled too.
            if (! $event->isOpen()) {
                throw ValidationException::withMessages(['event' => 'Event ini sudah selesai atau dibatalkan.']);
            }

            $event->update([
                'status' => StockEventStatus::CANCELLED->value,
                'draft_type' => null,
            ]);
        });
    }
}
