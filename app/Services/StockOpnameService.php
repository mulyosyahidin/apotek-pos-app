<?php

namespace App\Services;

use App\Enums\ProductStatus;
use App\Enums\StockEventStatus;
use App\Enums\StockEventType;
use App\Enums\StockTransactionType;
use App\Enums\UserRole;
use App\Models\Product;
use App\Models\Product_stock_history;
use App\Models\ProductBatch;
use App\Models\StockEvent;
use App\Models\StockOpnameItem;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Stock opname (stock count) per batch.
 *
 * A line holds the batch's stock at the moment it was counted (system_stock)
 * and the physical count. Completing applies counted - system to the batch's
 * current stock, so sales made between counting and completing are kept.
 */
class StockOpnameService
{
    /** products.stock is an unsigned smallint. */
    private const MAX_PRODUCT_STOCK = 65535;

    public function __construct(private ProductStockService $stock) {}

    /**
     * Add every batch with stock of the given products; a product without any
     * stock gets its newest batch, so stock found on the shelf can be counted.
     * Batches already in the opname are skipped.
     *
     * @param  iterable<int>  $productIds
     * @return int The number of lines added
     */
    public function addProducts(StockEvent $event, iterable $productIds, ?User $actor = null): int
    {
        $productIds = collect($productIds)->map(fn ($id) => (int) $id)->unique()->values();

        return DB::transaction(function () use ($event, $productIds, $actor) {
            $event = $this->lockOpen($event, $actor);

            $existing = $event->opnameItems()->whereNotNull('product_batch_id')->pluck('product_batch_id')->flip();
            $added = 0;
            $now = now();

            foreach ($productIds->chunk(500) as $chunk) {
                $products = Product::whereIn('id', $chunk)->pluck('id');

                $batches = ProductBatch::whereIn('product_id', $products)
                    ->where('stock', '>', 0)
                    ->fefo()
                    ->get(['id', 'product_id', 'batch_number', 'expire_date']);

                $withoutStock = $products->diff($batches->pluck('product_id')->unique());

                if ($withoutStock->isNotEmpty()) {
                    $newest = ProductBatch::whereIn('id', ProductBatch::whereIn('product_id', $withoutStock)
                        ->selectRaw('MAX(id)')
                        ->groupBy('product_id'))
                        ->get(['id', 'product_id', 'batch_number', 'expire_date']);

                    $batches = $batches->concat($newest);
                }

                $rows = $batches
                    ->reject(fn (ProductBatch $batch) => $existing->has($batch->id))
                    ->map(fn (ProductBatch $batch) => [
                        'stock_event_id' => $event->id,
                        'product_id' => $batch->product_id,
                        'product_batch_id' => $batch->id,
                        'is_new_batch' => false,
                        'batch_number' => $batch->batch_number,
                        'expire_date' => $batch->expire_date,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])
                    ->values();

                foreach ($rows->chunk(500) as $insert) {
                    StockOpnameItem::insert($insert->all());
                }

                $added += $rows->count();
            }

            return $added;
        });
    }

    /**
     * Add the active products of a supplier (main supplier or received from it).
     */
    public function addSupplier(StockEvent $event, Supplier $supplier, ?User $actor = null): int
    {
        $ids = Product::where('status', ProductStatus::ACTIVE->value)
            ->whereHas('suppliers', fn ($query) => $query->whereKey($supplier->id))
            ->pluck('id');

        return $this->addProducts($event, $ids, $actor);
    }

    /**
     * Add every active product (a full stock count).
     */
    public function addAllActive(StockEvent $event, ?User $actor = null): int
    {
        return $this->addProducts($event, Product::where('status', ProductStatus::ACTIVE->value)->pluck('id'), $actor);
    }

    /**
     * A batch found on the shelf that the system does not know. It is counted
     * right away (its system stock is 0) and created when the opname completes.
     */
    public function addNewBatch(
        StockEvent $event,
        Product $product,
        string $batchNumber,
        ?string $expireDate,
        float $purchasePrice,
        int $counted,
        User $countedBy,
        ?string $note = null,
    ): StockOpnameItem {
        return DB::transaction(function () use ($event, $product, $batchNumber, $expireDate, $purchasePrice, $counted, $countedBy, $note) {
            $event = $this->lockOpen($event, $countedBy);

            $sameBatch = fn ($query) => $query->where('product_id', $product->id)
                ->where('batch_number', $batchNumber)
                ->when(
                    $expireDate === null,
                    fn ($query) => $query->whereNull('expire_date'),
                    fn ($query) => $query->where('expire_date', $expireDate),
                );

            if ($sameBatch($event->opnameItems())->exists()) {
                throw ValidationException::withMessages([
                    'batch_number' => 'Batch ini sudah ada di daftar opname. Isi hitungannya di baris batch tersebut.',
                ]);
            }

            if ($sameBatch(ProductBatch::query())->exists()) {
                throw ValidationException::withMessages([
                    'batch_number' => 'Batch ini sudah tercatat di sistem. Tambahkan produknya ke opname, lalu hitung di baris batch tersebut.',
                ]);
            }

            return $event->opnameItems()->create([
                'product_id' => $product->id,
                'is_new_batch' => true,
                'batch_number' => $batchNumber,
                'expire_date' => $expireDate,
                'purchase_price' => $purchasePrice,
                'system_stock' => 0,
                'counted_stock' => $counted,
                'note' => $note,
                'counted_at' => now(),
                'counted_by' => $countedBy->id,
            ]);
        });
    }

    /**
     * Record the physical count of a line. The batch's stock at this moment
     * becomes the line's system stock; counting again takes a new snapshot.
     */
    public function count(StockOpnameItem $item, int $counted, User $countedBy, ?string $note = null): void
    {
        DB::transaction(function () use ($item, $counted, $countedBy, $note) {
            $this->lockOpen($item->event, $countedBy);

            $item->update([
                'system_stock' => $item->is_new_batch ? 0 : (int) ProductBatch::whereKey($item->product_batch_id)->value('stock'),
                'counted_stock' => $counted,
                'note' => $note,
                'counted_at' => now(),
                'counted_by' => $countedBy->id,
            ]);
        });
    }

    /**
     * Mark uncounted lines (or the given lines) as counted with the system
     * stock, i.e. no difference. For the admin reviewing the opname.
     *
     * @param  list<int>|null  $itemIds
     * @return int The number of lines filled in
     */
    public function matchSystem(StockEvent $event, User $countedBy, ?array $itemIds = null): int
    {
        return DB::transaction(function () use ($event, $countedBy, $itemIds) {
            $event = $this->lockOpen($event, $countedBy);

            $items = $event->opnameItems()
                ->where('is_new_batch', false)
                ->when($itemIds === null, fn ($query) => $query->whereNull('counted_stock'))
                ->when($itemIds !== null, fn ($query) => $query->whereKey($itemIds))
                ->with('batch:id,stock')
                ->get();

            foreach ($items as $item) {
                $stock = (int) ($item->batch->stock ?? 0);

                $item->update([
                    'system_stock' => $stock,
                    'counted_stock' => $stock,
                    'counted_at' => now(),
                    'counted_by' => $countedBy->id,
                ]);
            }

            return $items->count();
        });
    }

    /**
     * Remove a product (all its lines) from the opname.
     */
    public function removeProduct(StockEvent $event, int $productId, ?User $actor = null): void
    {
        DB::transaction(function () use ($event, $productId, $actor) {
            $this->lockOpen($event, $actor)->opnameItems()->where('product_id', $productId)->delete();
        });
    }

    /**
     * Remove one line. Only new-batch lines: an existing batch is counted with
     * the rest of its product, or the whole product is removed.
     */
    public function removeNewBatch(StockOpnameItem $item, ?User $actor = null): void
    {
        if (! $item->is_new_batch) {
            throw ValidationException::withMessages([
                'item' => 'Batch yang sudah tercatat tidak bisa dihapus sendiri. Hapus produknya dari opname bila tidak ingin dihitung.',
            ]);
        }

        DB::transaction(function () use ($item, $actor) {
            $this->lockOpen($item->event, $actor);
            $item->delete();
        });
    }

    /**
     * Counts and differences for the review. Value = difference x purchase
     * price of the batch (or of the new-batch line).
     *
     * @return array{lines: int, counted: int, uncounted: int, matched: int, over: int, short: int, over_quantity: int, short_quantity: int, over_value: float, short_value: float}
     */
    public function summary(StockEvent $event): array
    {
        $items = $event->opnameItems()->with('batch:id,purchase_price')->get();

        $summary = [
            'lines' => $items->count(),
            'counted' => 0,
            'uncounted' => 0,
            'matched' => 0,
            'over' => 0,
            'short' => 0,
            'over_quantity' => 0,
            'short_quantity' => 0,
            'over_value' => 0.0,
            'short_value' => 0.0,
        ];

        foreach ($items as $item) {
            $difference = $item->difference();

            if ($difference === null) {
                $summary['uncounted']++;

                continue;
            }

            $summary['counted']++;
            $price = (float) ($item->is_new_batch ? $item->purchase_price : ($item->batch->purchase_price ?? 0));

            if ($difference === 0) {
                $summary['matched']++;
            } elseif ($difference > 0) {
                $summary['over']++;
                $summary['over_quantity'] += $difference;
                $summary['over_value'] += $difference * $price;
            } else {
                $summary['short']++;
                $summary['short_quantity'] += -$difference;
                $summary['short_value'] += -$difference * $price;
            }
        }

        return $summary;
    }

    /**
     * Apply the counts: every line must be counted. Each batch gets
     * counted - system added to its current stock (never below 0), new
     * batches are created, and every product whose stock changed gets a stock
     * history row. All or nothing.
     *
     * @throws ValidationException
     */
    public function complete(StockEvent $event, User $user): void
    {
        DB::transaction(function () use ($event, $user) {
            $event = $this->lockOpen($event, $user);

            $items = $event->opnameItems()->orderBy('product_id')->orderBy('id')->get();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['event' => 'Tambahkan minimal satu produk sebelum menyelesaikan stok opname.']);
            }

            $uncounted = $items->whereNull('counted_stock')->count();
            if ($uncounted > 0) {
                throw ValidationException::withMessages(['event' => $uncounted.' batch belum dihitung. Isi hitungannya atau gunakan "Sama dengan sistem".']);
            }

            foreach ($items->groupBy('product_id') as $productId => $lines) {
                $product = Product::withTrashed()->whereKey($productId)->lockForUpdate()->firstOrFail();

                if ($product->trashed()) {
                    throw ValidationException::withMessages(['event' => 'Produk '.$product->name.' sudah dihapus. Hapus produknya dari stok opname ini.']);
                }

                $stockBefore = (int) $product->stock;

                foreach ($lines as $line) {
                    if ($line->is_new_batch) {
                        // The batch may have been created by a receipt meanwhile.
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
                            $batch->update(['stock' => $batch->stock + $line->counted_stock]);
                        } else {
                            $batch = ProductBatch::create([
                                'product_id' => $product->id,
                                'batch_number' => $line->batch_number,
                                'expire_date' => $line->expire_date,
                                'stock' => $line->counted_stock,
                                'purchase_price' => $line->purchase_price ?? 0,
                            ]);
                        }

                        $line->update(['product_batch_id' => $batch->id]);

                        continue;
                    }

                    $batch = ProductBatch::whereKey($line->product_batch_id)->lockForUpdate()->first();

                    if (! $batch) {
                        throw ValidationException::withMessages(['event' => 'Batch '.$line->batch_number.' produk '.$product->name.' sudah tidak ada. Hapus produknya dari opname lalu tambahkan lagi.']);
                    }

                    $batch->update([
                        'stock' => max(0, (int) $batch->stock + $line->difference()),
                    ]);
                }

                $stockAfter = (int) ProductBatch::where('product_id', $product->id)->sum('stock');

                if ($stockAfter > self::MAX_PRODUCT_STOCK) {
                    throw ValidationException::withMessages(['event' => 'Stok produk '.$product->name.' akan melebihi '.self::MAX_PRODUCT_STOCK.' setelah stok opname ini.']);
                }

                $this->stock->refresh($product);

                if ($product->stock === $stockBefore) {
                    continue;
                }

                Product_stock_history::create([
                    'user_id' => $user->id,
                    'product_id' => $product->id,
                    'transaction_type' => StockTransactionType::STOCK_UPDATE->value,
                    'action_id' => $event->id,
                    'stock_before' => $stockBefore,
                    'stock_after' => $product->stock,
                    'stock_change' => $product->stock - $stockBefore,
                    'description' => 'Stok opname '.$event->number.' oleh '.$user->name,
                ]);
            }

            $event->update([
                'status' => StockEventStatus::COMPLETED->value,
                'draft_type' => null,
                'completed_at' => now(),
                'review_note' => null,
            ]);
        });
    }

    /**
     * The counter is done: every line is counted, and the opname waits for an
     * admin (status in_review). Counters can no longer change it.
     *
     * @throws ValidationException
     */
    public function requestReview(StockEvent $event, User $user): void
    {
        DB::transaction(function () use ($event, $user) {
            $event = $this->lockOpen($event, $user);

            if (! $event->isDraft()) {
                throw ValidationException::withMessages(['event' => 'Stok opname ini sudah menunggu review.']);
            }

            $lines = $event->opnameItems()->count();
            $uncounted = $event->opnameItems()->whereNull('counted_stock')->count();

            if ($lines === 0) {
                throw ValidationException::withMessages(['event' => 'Tambahkan dan hitung minimal satu produk sebelum meminta review.']);
            }

            if ($uncounted > 0) {
                throw ValidationException::withMessages(['event' => $uncounted.' batch belum dihitung. Hitung semua batch sebelum meminta review.']);
            }

            $event->update([
                'status' => StockEventStatus::IN_REVIEW->value,
                'review_requested_at' => now(),
                'review_requested_by' => $user->id,
                'review_note' => null,
            ]);
        });
    }

    /**
     * Send an opname in review back to the counters (e.g. to recount a
     * shelf), with an optional note for them.
     *
     * @throws ValidationException
     */
    public function returnToCounter(StockEvent $event, User $admin, ?string $note = null): void
    {
        DB::transaction(function () use ($event, $admin, $note) {
            $event = $this->lockOpen($event, $admin);

            if (! $event->isInReview()) {
                throw ValidationException::withMessages(['event' => 'Stok opname ini tidak sedang menunggu review.']);
            }

            $event->update([
                'status' => StockEventStatus::DRAFT->value,
                'review_requested_at' => null,
                'review_requested_by' => null,
                'review_note' => $note,
            ]);
        });
    }

    /**
     * Lock the opname row and check it can still be changed: a draft, or in
     * review for an admin (a counter cannot change an opname in review).
     * Completing takes the same lock, so changes wait for a completion in
     * progress and are then refused. A null actor (internal use) is not
     * restricted. Call inside a DB transaction.
     */
    private function lockOpen(StockEvent $event, ?User $actor = null): StockEvent
    {
        $locked = StockEvent::whereKey($event->id)->lockForUpdate()->firstOrFail();

        if ($locked->type !== StockEventType::STOCK_OPNAME->value) {
            throw ValidationException::withMessages(['event' => 'Event ini bukan stok opname.']);
        }

        if (! $locked->isOpen()) {
            throw ValidationException::withMessages(['event' => 'Stok opname ini sudah selesai atau dibatalkan, tidak bisa diubah.']);
        }

        if ($locked->isInReview() && $actor !== null && $actor->role !== UserRole::ADMIN) {
            throw ValidationException::withMessages(['event' => 'Stok opname sedang menunggu review admin, hitungan tidak bisa diubah. Minta admin mengembalikannya bila perlu dihitung ulang.']);
        }

        return $locked;
    }
}
