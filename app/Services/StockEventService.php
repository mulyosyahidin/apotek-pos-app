<?php

namespace App\Services;

use App\Enums\StockEventStatus;
use App\Enums\StockTransactionType;
use App\Models\Product;
use App\Models\Product_stock_history;
use App\Models\ProductBatch;
use App\Models\StockEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockEventService
{
    /** products.stock is an unsigned smallint. */
    private const MAX_PRODUCT_STOCK = 65535;

    public function __construct(private ProductStockService $stock) {}

    /**
     * Complete a goods receipt: every line is added to its batch (created when
     * the product has no batch with that number and expiry), the product's
     * stock, latest purchase price and, when the line has one, sell price are
     * updated, and a stock history row is written. All or nothing.
     *
     * @throws ValidationException
     */
    public function completeReceipt(StockEvent $event, User $user): void
    {
        DB::transaction(function () use ($event, $user) {
            $event = StockEvent::whereKey($event->id)->lockForUpdate()->firstOrFail();

            if (! $event->isDraft()) {
                throw ValidationException::withMessages(['event' => 'Event ini sudah selesai atau dibatalkan.']);
            }

            $items = $event->items()->orderBy('product_id')->orderBy('id')->get();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['event' => 'Tambahkan minimal satu barang sebelum menyelesaikan penerimaan.']);
            }

            foreach ($items->groupBy('product_id') as $productId => $lines) {
                $product = Product::withTrashed()->whereKey($productId)->lockForUpdate()->firstOrFail();

                if ($product->trashed()) {
                    throw ValidationException::withMessages(['event' => 'Produk '.$product->name.' sudah dihapus. Hapus barisnya dari penerimaan ini.']);
                }

                $stockBefore = (int) $product->stock;

                if ($stockBefore + $lines->sum('quantity') > self::MAX_PRODUCT_STOCK) {
                    throw ValidationException::withMessages(['event' => 'Stok produk '.$product->name.' akan melebihi '.self::MAX_PRODUCT_STOCK.' setelah penerimaan ini.']);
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
                        $batch->update([
                            'stock' => $batch->stock + $line->quantity,
                            'purchase_price' => $line->purchase_price,
                        ]);
                    } else {
                        $batch = ProductBatch::create([
                            'product_id' => $product->id,
                            'batch_number' => $line->batch_number,
                            'expire_date' => $line->expire_date,
                            'stock' => $line->quantity,
                            'purchase_price' => $line->purchase_price,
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
                    fn ($best, $line) => $best === null || (float) $line->purchase_price >= (float) $best->purchase_price ? $line : $best,
                );
                $product->batch_number = $main->batch_number;
                $product->purchase_price = $main->purchase_price;

                $sellPrice = $lines->last(fn ($line) => $line->sell_price !== null)?->sell_price;
                if ($sellPrice !== null) {
                    $product->general_sell_price = $sellPrice;
                }

                $this->stock->refresh($product);

                if ($event->supplier_id) {
                    $product->suppliers()->syncWithoutDetaching([
                        $event->supplier_id => ['last_received_at' => $event->event_date],
                    ]);
                }

                Product_stock_history::create([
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

            // A stock opname in review can be cancelled too.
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
