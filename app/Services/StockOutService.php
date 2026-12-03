<?php

namespace App\Services;

use App\Enums\StockEventStatus;
use App\Enums\StockEventType;
use App\Enums\StockOutReason;
use App\Enums\StockTransactionType;
use App\Enums\UserRole;
use App\Models\Product;
use App\Models\Product_stock_history;
use App\Models\ProductBatch;
use App\Models\StockEvent;
use App\Models\StockEventItem;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Stock out (Barang Keluar): stock that leaves for another reason than a sale,
 * e.g. destroyed shortly before its expiry, broken or lost. One reason per
 * event, one line per batch.
 *
 * A cashier enters a draft and submits it (status waiting_approval); an admin
 * completes it, sends it back with a note, or cancels it. An admin can also
 * complete their own draft. Sales are not held meanwhile: completing checks
 * that every batch still has the quantity.
 */
class StockOutService
{
    public function __construct(private ProductStockService $stock) {}

    /**
     * The user's open stock out, or a new draft. A new draft gets $reason
     * (an open one keeps its own).
     */
    public function draftFor(User $user, ?StockOutReason $reason = null): StockEvent
    {
        $draftKey = StockEvent::draftKey(StockEventType::STOCK_OUT, $user->id);

        $open = StockEvent::where('draft_type', $draftKey)->first();
        if ($open) {
            return $open;
        }

        try {
            return StockEvent::create([
                'number' => StockEvent::nextNumber(StockEventType::STOCK_OUT),
                'type' => StockEventType::STOCK_OUT->value,
                'reason' => $reason?->value,
                'status' => StockEventStatus::DRAFT->value,
                'draft_type' => $draftKey,
                'user_id' => $user->id,
                'event_date' => today(),
            ]);
        } catch (UniqueConstraintViolationException $e) {
            // The same user started one at the same moment (e.g. a double click).
            return StockEvent::where('draft_type', $draftKey)->first() ?? throw $e;
        }
    }

    /**
     * Save the header: any of event_date, reason, note and disposal (already
     * validated). The destruction details are dropped when the reason is not
     * disposal, so a report never shows stale ones.
     *
     * @param  array{event_date?: string, reason?: string|null, note?: string|null, disposal?: array<string, mixed>|null}  $data
     */
    public function updateHeader(StockEvent $event, array $data, User $actor): void
    {
        DB::transaction(function () use ($event, $data, $actor) {
            $event = $this->lockOpen($event, $actor);
            $event->fill(array_intersect_key($data, array_flip(['event_date', 'reason', 'note', 'disposal'])));

            if (! $event->stockOutReason()?->needsDisposalRecord()) {
                $event->disposal = null;
            }

            $event->save();
        });
    }

    /**
     * Add a batch. The quantity defaults to all of the batch's stock.
     *
     * @throws ValidationException
     */
    public function addBatch(StockEvent $event, ProductBatch $batch, User $actor, ?int $quantity = null, ?string $note = null): StockEventItem
    {
        return DB::transaction(function () use ($event, $batch, $actor, $quantity, $note) {
            $event = $this->lockOpen($event, $actor);
            $batch = ProductBatch::with('product')->whereKey($batch->id)->firstOrFail();

            if ($batch->product === null) {
                throw ValidationException::withMessages(['batch' => 'Produk batch ini sudah dihapus.']);
            }

            if ($event->items()->where('product_batch_id', $batch->id)->exists()) {
                throw ValidationException::withMessages(['batch' => 'Batch '.$batch->batch_number.' sudah ada di daftar. Ubah jumlahnya di baris tersebut.']);
            }

            if ((int) $batch->stock <= 0) {
                throw ValidationException::withMessages(['batch' => 'Batch '.$batch->batch_number.' tidak punya stok.']);
            }

            $quantity ??= (int) $batch->stock;
            $this->ensureQuantity($quantity, $batch);

            return $event->items()->create([
                'product_id' => $batch->product_id,
                'product_batch_id' => $batch->id,
                'batch_number' => $batch->batch_number,
                'expire_date' => $batch->expire_date,
                'quantity' => $quantity,
                'note' => $note,
                // Taken from the batch when the event completes.
                'purchase_price' => null,
            ]);
        });
    }

    /**
     * Put batches up for destruction (from the expiry monitor): each goes
     * with all of its stock into the user's open stock out, a new one with
     * reason disposal when they have none. A draft without a reason gets
     * disposal; one with another reason is refused, so expired goods never
     * end up reported as e.g. lost. Batches already in it, without stock or
     * of a deleted product are skipped.
     *
     * @param  iterable<int>  $batchIds
     * @return array{event: StockEvent, added: int, skipped: int}
     *
     * @throws ValidationException
     */
    public function addForDisposal(User $user, iterable $batchIds): array
    {
        $event = $this->draftFor($user, StockOutReason::DISPOSAL);
        $batchIds = collect($batchIds)->map(fn ($id) => (int) $id)->unique()->values();

        return DB::transaction(function () use ($event, $user, $batchIds) {
            $event = $this->lockOpen($event, $user);
            $reason = $event->stockOutReason();

            if ($reason !== null && $reason !== StockOutReason::DISPOSAL) {
                throw ValidationException::withMessages([
                    'batch_ids' => 'Barang keluar '.$event->number.' Anda yang masih terbuka beralasan '.$reason->label()
                        .'. Ubah alasannya menjadi Pemusnahan, atau selesaikan/batalkan dulu.',
                ]);
            }

            if ($reason === null) {
                $event->update(['reason' => StockOutReason::DISPOSAL->value]);
            }

            $taken = $event->items()->pluck('product_batch_id')->filter()->flip();
            $batches = ProductBatch::with('product:id')->whereIn('id', $batchIds)->get()->keyBy('id');
            $added = 0;

            foreach ($batchIds as $id) {
                $batch = $batches->get($id);

                if (! $batch || $batch->product === null || (int) $batch->stock <= 0 || $taken->has($id)) {
                    continue;
                }

                $event->items()->create([
                    'product_id' => $batch->product_id,
                    'product_batch_id' => $batch->id,
                    'batch_number' => $batch->batch_number,
                    'expire_date' => $batch->expire_date,
                    'quantity' => (int) $batch->stock,
                    'purchase_price' => null,
                ]);
                $taken->put($id, true);
                $added++;
            }

            return ['event' => $event, 'added' => $added, 'skipped' => $batchIds->count() - $added];
        });
    }

    /**
     * Change a line's quantity and note.
     *
     * @throws ValidationException
     */
    public function updateItem(StockEventItem $item, int $quantity, ?string $note, User $actor): void
    {
        DB::transaction(function () use ($item, $quantity, $note, $actor) {
            $this->lockOpen($item->event, $actor);

            $batch = ProductBatch::find($item->product_batch_id);
            if (! $batch) {
                throw ValidationException::withMessages(['quantity' => 'Batch '.$item->batch_number.' sudah tidak ada. Hapus barisnya.']);
            }

            $this->ensureQuantity($quantity, $batch);
            $item->update(['quantity' => $quantity, 'note' => $note]);
        });
    }

    public function removeItem(StockEventItem $item, User $actor): void
    {
        DB::transaction(function () use ($item, $actor) {
            $this->lockOpen($item->event, $actor);
            $item->delete();
        });
    }

    /**
     * A cashier hands the stock out to an admin; they can no longer change
     * it. The destruction details may still be missing (the admin fills them
     * in).
     *
     * @throws ValidationException
     */
    public function submit(StockEvent $event, User $user): void
    {
        DB::transaction(function () use ($event, $user) {
            $event = $this->lockOpen($event, $user);

            if (! $event->isDraft()) {
                throw ValidationException::withMessages(['event' => 'Barang keluar ini sudah diajukan ke admin.']);
            }

            if ($event->stockOutReason() === null) {
                throw ValidationException::withMessages(['reason' => 'Pilih alasan barang keluar sebelum mengajukan.']);
            }

            if (! $event->items()->exists()) {
                throw ValidationException::withMessages(['event' => 'Tambahkan minimal satu batch sebelum mengajukan.']);
            }

            $event->update([
                'status' => StockEventStatus::WAITING_APPROVAL->value,
                'review_requested_at' => now(),
                'review_requested_by' => $user->id,
                'review_note' => null,
            ]);
        });
    }

    /**
     * Send a submitted stock out back to its cashier, with an optional note.
     *
     * @throws ValidationException
     */
    public function returnToSubmitter(StockEvent $event, User $admin, ?string $note = null): void
    {
        $this->ensureAdmin($admin);

        DB::transaction(function () use ($event, $admin, $note) {
            $event = $this->lockOpen($event, $admin);

            if (! $event->isWaitingApproval()) {
                throw ValidationException::withMessages(['event' => 'Barang keluar ini tidak sedang menunggu persetujuan.']);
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
     * Take every line out of its batch, save the batch's purchase price on the
     * line (for the loss value), refresh the products and write a stock
     * history row per product. All or nothing: a batch that no longer holds
     * the quantity (sold meanwhile) stops it.
     *
     * @throws ValidationException
     */
    public function complete(StockEvent $event, User $user): void
    {
        $this->ensureAdmin($user);

        DB::transaction(function () use ($event, $user) {
            $event = $this->lockOpen($event, $user);
            $reason = $event->stockOutReason();

            if ($reason === null) {
                throw ValidationException::withMessages(['reason' => 'Pilih alasan barang keluar.']);
            }

            if ($reason->needsDisposalRecord()) {
                $this->ensureDisposalRecord($event);
            }

            $items = $event->items()->orderBy('product_id')->orderBy('id')->get();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['event' => 'Tambahkan minimal satu batch sebelum menyelesaikan.']);
            }

            $short = [];

            foreach ($items->groupBy('product_id') as $productId => $lines) {
                $product = Product::withTrashed()->whereKey($productId)->lockForUpdate()->firstOrFail();

                if ($product->trashed()) {
                    throw ValidationException::withMessages(['event' => 'Produk '.$product->name.' sudah dihapus. Hapus barisnya dari barang keluar ini.']);
                }

                $stockBefore = (int) $product->stock;

                foreach ($lines as $line) {
                    $batch = ProductBatch::whereKey($line->product_batch_id)->lockForUpdate()->first();

                    if (! $batch || (int) $batch->stock < $line->quantity) {
                        $short[] = $product->name.' batch '.$line->batch_number.' (sisa '.(int) ($batch->stock ?? 0).', diminta '.$line->quantity.')';

                        continue;
                    }

                    $batch->update(['stock' => $batch->stock - $line->quantity]);
                    $line->update(['purchase_price' => $batch->purchase_price]);
                }

                if ($short) {
                    continue;
                }

                $this->stock->refresh($product);

                Product_stock_history::create([
                    'user_id' => $user->id,
                    'product_id' => $product->id,
                    'transaction_type' => StockTransactionType::STOCK_UPDATE->value,
                    'action_id' => $event->id,
                    'stock_before' => $stockBefore,
                    'stock_after' => $product->stock,
                    'stock_change' => $product->stock - $stockBefore,
                    'description' => 'Barang keluar '.$event->number.' ('.$reason->label().') oleh '.$user->name,
                ]);
            }

            if ($short) {
                // Rolls back the batches already taken from.
                throw ValidationException::withMessages(['event' => 'Stok batch tidak cukup (mungkin sudah terjual): '.implode('; ', $short).'. Ubah jumlahnya atau hapus barisnya.']);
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
     * Cancel an open stock out. Stock was not changed, so nothing is undone.
     */
    public function cancel(StockEvent $event, User $actor): void
    {
        DB::transaction(function () use ($event, $actor) {
            $this->lockOpen($event, $actor)->update([
                'status' => StockEventStatus::CANCELLED->value,
                'draft_type' => null,
            ]);
        });
    }

    /**
     * Number of lines, quantity and loss value (quantity x purchase price).
     * An open event values its lines at their batch's current purchase price,
     * a completed one at the price saved when it completed.
     *
     * @return array{lines: int, quantity: int, value: float}
     */
    public function summary(StockEvent $event): array
    {
        $items = $event->items()->with('batch:id,purchase_price')->get();
        $open = $event->isOpen();

        return [
            'lines' => $items->count(),
            'quantity' => (int) $items->sum('quantity'),
            'value' => (float) $items->sum(fn (StockEventItem $item) => $item->quantity
                * (float) ($open ? ($item->batch->purchase_price ?? 0) : ($item->purchase_price ?? 0))),
        ];
    }

    /**
     * Only an admin approves (completes) a stock out or sends it back.
     *
     * @throws ValidationException
     */
    private function ensureAdmin(User $user): void
    {
        if ($user->role !== UserRole::ADMIN) {
            throw ValidationException::withMessages(['event' => 'Hanya admin yang bisa menyetujui barang keluar.']);
        }
    }

    /**
     * @throws ValidationException
     */
    private function ensureQuantity(int $quantity, ProductBatch $batch): void
    {
        if ($quantity < 1) {
            throw ValidationException::withMessages(['quantity' => 'Jumlah minimal 1.']);
        }

        if ($quantity > (int) $batch->stock) {
            throw ValidationException::withMessages(['quantity' => 'Jumlah melebihi stok batch '.$batch->batch_number.' ('.(int) $batch->stock.').']);
        }
    }

    /**
     * A destruction report needs at least how the goods were destroyed and the
     * responsible pharmacist.
     *
     * @throws ValidationException
     */
    private function ensureDisposalRecord(StockEvent $event): void
    {
        $disposal = $event->disposal ?? [];
        $missing = [];

        if (blank($disposal['method'] ?? null)) {
            $missing[] = 'cara pemusnahan';
        }

        if (blank($disposal['pharmacist_name'] ?? null)) {
            $missing[] = 'nama apoteker penanggung jawab';
        }

        if ($missing) {
            throw ValidationException::withMessages(['disposal' => 'Lengkapi data pemusnahan: '.implode(', ', $missing).'.']);
        }
    }

    /**
     * Lock the event row and check it can still be changed: a draft, or one
     * waiting for approval for an admin (a cashier cannot change it once
     * submitted). Completing takes the same lock, so changes wait for a
     * completion in progress and are then refused. Call inside a DB
     * transaction.
     *
     * @throws ValidationException
     */
    private function lockOpen(StockEvent $event, User $actor): StockEvent
    {
        $locked = StockEvent::whereKey($event->id)->lockForUpdate()->firstOrFail();

        if ($locked->type !== StockEventType::STOCK_OUT->value) {
            throw ValidationException::withMessages(['event' => 'Event ini bukan barang keluar.']);
        }

        if (! $locked->isOpen()) {
            throw ValidationException::withMessages(['event' => 'Barang keluar ini sudah selesai atau dibatalkan, tidak bisa diubah.']);
        }

        if ($locked->isWaitingApproval() && $actor->role !== UserRole::ADMIN) {
            throw ValidationException::withMessages(['event' => 'Barang keluar ini sedang menunggu persetujuan admin, tidak bisa diubah.']);
        }

        return $locked;
    }
}
