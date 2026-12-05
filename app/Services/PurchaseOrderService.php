<?php

namespace App\Services;

use App\Enums\PurchaseOrderStatus;
use App\Enums\StockEventStatus;
use App\Enums\StockEventType;
use App\Enums\SupplierStatus;
use App\Enums\UserRole;
use App\Models\Pharmacist;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockEvent;
use App\Models\Supplier;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Purchase orders (Pemesanan / Surat Pesanan) to suppliers. An order never
 * changes stock.
 *
 * A supplier has one order being put together at a time (a draft, or one
 * waiting for approval), shared by everyone: cashiers add what runs out, an
 * admin completes the prices and marks it ordered, which gives it its number.
 * Cashiers never set prices; a line gets the product's latest purchase price
 * as its estimate. Once ordered only an admin changes it, closes it when the
 * rest will not come, or cancels it.
 */
class PurchaseOrderService
{
    public function __construct(
        private PurchaseOrderSettings $settings,
        private PurchaseOrderProgress $progress,
    ) {}

    /**
     * The supplier's order being put together, or a new draft.
     *
     * @throws ValidationException
     */
    public function draftFor(Supplier $supplier, User $actor): PurchaseOrder
    {
        $draftKey = PurchaseOrder::draftKey($supplier->id);
        $open = PurchaseOrder::where('draft_key', $draftKey)->first();

        if ($open) {
            if ($open->status === PurchaseOrderStatus::WAITING_APPROVAL && ! $this->isAdmin($actor)) {
                throw ValidationException::withMessages(['supplier_id' => 'Pemesanan ke '.$supplier->name.' sedang menunggu persetujuan admin. Tunggu sampai dipesan, lalu buat pemesanan baru.']);
            }

            return $open;
        }

        if ($supplier->trashed() || $supplier->status !== SupplierStatus::ACTIVE->value) {
            throw ValidationException::withMessages(['supplier_id' => 'Supplier '.$supplier->name.' tidak aktif.']);
        }

        try {
            return PurchaseOrder::create([
                'status' => PurchaseOrderStatus::DRAFT,
                'draft_key' => $draftKey,
                'supplier_id' => $supplier->id,
                'user_id' => $actor->id,
                'order_date' => today(),
            ]);
        } catch (UniqueConstraintViolationException $e) {
            // Someone started one for the same supplier at the same moment.
            return PurchaseOrder::where('draft_key', $draftKey)->first() ?? throw $e;
        }
    }

    /**
     * Save the note. The order date is set when it is ordered (it decides
     * the number), and stays as it is after.
     *
     * @throws ValidationException
     */
    public function updateNote(PurchaseOrder $order, ?string $note, User $actor): void
    {
        DB::transaction(function () use ($order, $note, $actor) {
            $this->lockEditable($order, $actor)->update(['note' => $note]);
        });
    }

    /**
     * Add a product, in a package ($packageId) or its base unit. The line's
     * estimated price is $price when an admin gives one, else the product's
     * latest purchase price for the unit.
     *
     * @throws ValidationException
     */
    public function addItem(PurchaseOrder $order, Product $product, int $quantity, ?int $packageId, User $actor, float|int|string|null $price = null, ?string $note = null): PurchaseOrderItem
    {
        return DB::transaction(function () use ($order, $product, $quantity, $packageId, $actor, $price, $note) {
            $order = $this->lockEditable($order, $actor);
            $product = Product::withTrashed()->whereKey($product->id)->firstOrFail();

            if ($product->trashed()) {
                throw ValidationException::withMessages(['product_id' => 'Produk '.$product->name.' sudah dihapus.']);
            }

            if ($order->items()->where('product_id', $product->id)->exists()) {
                throw ValidationException::withMessages(['product_id' => $product->name.' sudah ada di daftar. Ubah jumlahnya di baris tersebut.']);
            }

            $unit = $this->lineUnit($packageId, $product, null);
            $this->ensureQuantity($quantity, $unit);

            return $order->items()->create($unit + [
                'product_id' => $product->id,
                'quantity' => $quantity,
                'purchase_price' => $this->isAdmin($actor) && $price !== null ? $price : $this->estimatedPrice($product, $unit['unit_factor']),
                'note' => $note,
            ]);
        });
    }

    /**
     * Change a line's quantity, unit and note; an admin also sets its price
     * ($price null clears it). A cashier changing the unit gets the estimated
     * price of the new unit.
     *
     * @throws ValidationException
     */
    public function updateItem(PurchaseOrderItem $item, int $quantity, ?int $packageId, User $actor, float|int|string|null $price = null, ?string $note = null): void
    {
        DB::transaction(function () use ($item, $quantity, $packageId, $actor, $price, $note) {
            // The order first, as everywhere else, then its line.
            $order = $this->lockEditable($item->order, $actor);
            $item = PurchaseOrderItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
            $product = Product::withTrashed()->findOrFail($item->product_id);

            $unit = $this->lineUnit($packageId, $product, $item);
            $this->ensureQuantity($quantity, $unit);

            $received = (int) $this->progress->received($order)->get($item->product_id, 0);
            if ($quantity * $unit['unit_factor'] < $received) {
                throw ValidationException::withMessages(['quantity' => 'Sudah diterima '.number_format($received, 0, ',', '.').' '.$product->unit()->value('name').'; jumlah pesanan tidak boleh kurang dari itu.']);
            }

            $changes = $unit + ['quantity' => $quantity, 'note' => $note];

            if ($this->isAdmin($actor)) {
                $changes['purchase_price'] = $price;
            } elseif ($unit['unit_factor'] !== $item->unit_factor) {
                $changes['purchase_price'] = $this->estimatedPrice($product, $unit['unit_factor']);
            }

            $item->update($changes);

            // Lowered to what came in already: the order may be complete now.
            $this->progress->refreshStatus($order);
        });
    }

    /**
     * @throws ValidationException
     */
    public function removeItem(PurchaseOrderItem $item, User $actor): void
    {
        DB::transaction(function () use ($item, $actor) {
            $order = $this->lockEditable($item->order, $actor);

            // An order sent out keeps at least one line; cancel or close it instead.
            if ($order->status->isAwaitingGoods() && $order->items()->count() <= 1) {
                throw ValidationException::withMessages(['order' => 'Pemesanan yang sudah dipesan minimal berisi satu barang. Batalkan atau tutup pemesanannya.']);
            }

            if ((int) $this->progress->received($order)->get($item->product_id, 0) > 0) {
                throw ValidationException::withMessages(['order' => 'Sebagian barang ini sudah diterima, barisnya tidak bisa dihapus. Turunkan jumlahnya atau tutup pemesanannya.']);
            }

            $item->delete();

            // The rest may all be in now.
            $this->progress->refreshStatus($order);
        });
    }

    /**
     * A cashier hands the draft to an admin; they can no longer change it.
     *
     * @throws ValidationException
     */
    public function submit(PurchaseOrder $order, User $user): void
    {
        DB::transaction(function () use ($order, $user) {
            $order = $this->lockEditable($order, $user);

            if ($order->status !== PurchaseOrderStatus::DRAFT) {
                throw ValidationException::withMessages(['order' => 'Pemesanan ini sudah diajukan ke admin.']);
            }

            $this->ensureHasItems($order, 'mengajukan');

            $order->update([
                'status' => PurchaseOrderStatus::WAITING_APPROVAL,
                'review_requested_at' => now(),
                'review_requested_by' => $user->id,
                'review_note' => null,
            ]);
        });
    }

    /**
     * Send a submitted order back to the cashiers, with an optional note.
     *
     * @throws ValidationException
     */
    public function returnToSubmitter(PurchaseOrder $order, User $admin, ?string $note = null): void
    {
        $this->ensureAdmin($admin);

        DB::transaction(function () use ($order, $admin, $note) {
            $order = $this->lockEditable($order, $admin);

            if ($order->status !== PurchaseOrderStatus::WAITING_APPROVAL) {
                throw ValidationException::withMessages(['order' => 'Pemesanan ini tidak sedang menunggu persetujuan.']);
            }

            $order->update([
                'status' => PurchaseOrderStatus::DRAFT,
                'review_requested_at' => null,
                'review_requested_by' => null,
                'review_note' => $note,
            ]);
        });
    }

    /**
     * Mark a draft (or one waiting for approval) as sent to the supplier:
     * it gets its number, dated $date (default today), signed by
     * $pharmacist (an active one; the letter leaves the name blank without),
     * and the supplier can start a new draft. Prices may still be missing
     * (they are estimates).
     *
     * @throws ValidationException
     */
    public function order(PurchaseOrder $order, User $admin, ?CarbonInterface $date = null, ?Pharmacist $pharmacist = null): void
    {
        $this->ensureAdmin($admin);

        if ($pharmacist && ! $pharmacist->is_active) {
            throw ValidationException::withMessages(['pharmacist_id' => 'Apoteker '.$pharmacist->name.' tidak aktif.']);
        }

        DB::transaction(function () use ($order, $admin, $date, $pharmacist) {
            $order = $this->lockEditable($order, $admin);

            if (! $order->status->isDraft()) {
                throw ValidationException::withMessages(['order' => 'Pemesanan ini sudah dipesan.']);
            }

            $this->ensureHasItems($order, 'memesan');

            $supplier = Supplier::withTrashed()->find($order->supplier_id);
            if (! $supplier || $supplier->trashed()) {
                throw ValidationException::withMessages(['order' => 'Supplier pemesanan ini sudah dihapus.']);
            }

            $date ??= today();

            $order->update($this->nextNumber($date) + [
                'status' => PurchaseOrderStatus::ORDERED,
                'draft_key' => null,
                'order_date' => $date,
                'ordered_at' => now(),
                'ordered_by' => $admin->id,
                'pharmacist_id' => $pharmacist?->id,
                'pharmacist_name' => $pharmacist?->name,
                'pharmacist_license' => $pharmacist?->license_number,
                'review_note' => null,
            ]);
        });
    }

    /**
     * Close an order the rest of the goods will not come for.
     *
     * @throws ValidationException
     */
    public function close(PurchaseOrder $order, User $admin, ?string $note = null): void
    {
        $this->ensureAdmin($admin);

        DB::transaction(function () use ($order, $admin, $note) {
            $order = $this->lockEditable($order, $admin);

            if (! $order->status->isAwaitingGoods()) {
                throw ValidationException::withMessages(['order' => 'Hanya pemesanan yang sudah dipesan yang bisa ditutup.']);
            }

            $this->ensureNoOpenReceipt($order);

            $order->update([
                'status' => PurchaseOrderStatus::CLOSED,
                'closed_at' => now(),
                'closed_by' => $admin->id,
                'close_note' => $note,
            ]);
        });
    }

    /**
     * Cancel an order nothing was received for. A cashier may only cancel a
     * draft they started; an order sent out is cancelled by an admin.
     *
     * @throws ValidationException
     */
    public function cancel(PurchaseOrder $order, User $actor): void
    {
        DB::transaction(function () use ($order, $actor) {
            $order = $this->lockEditable($order, $actor);

            if ($order->status === PurchaseOrderStatus::PARTIALLY_RECEIVED || $this->progress->hasReceipts($order)) {
                throw ValidationException::withMessages(['order' => 'Sebagian barang pemesanan ini sudah diterima. Tutup pemesanannya, jangan dibatalkan.']);
            }

            if (! $this->isAdmin($actor) && $order->user_id !== $actor->id) {
                throw ValidationException::withMessages(['order' => 'Hanya pembuat draft atau admin yang bisa membatalkan pemesanan ini.']);
            }

            $this->ensureNoOpenReceipt($order);

            $order->update([
                'status' => PurchaseOrderStatus::CANCELLED,
                'draft_key' => null,
                'cancelled_at' => now(),
            ]);
        });
    }

    /**
     * Refuse while a goods receipt of the order is still open: it could not
     * be approved once the order stops waiting for goods.
     *
     * @throws ValidationException
     */
    private function ensureNoOpenReceipt(PurchaseOrder $order): void
    {
        $open = $order->receipts()
            ->whereIn('status', [StockEventStatus::DRAFT->value, StockEventStatus::WAITING_APPROVAL->value])
            ->value('number');

        if ($open !== null) {
            throw ValidationException::withMessages(['order' => 'Penerimaan '.$open.' untuk pemesanan ini belum selesai. Setujui, batalkan, atau lepaskan dari pemesanan dulu.']);
        }
    }

    /**
     * The user's open goods receipt for the order's goods: theirs already
     * linked to it, their open receipt without an order (and without another
     * supplier) linked now, or a new draft. Another open receipt of theirs
     * must be completed or cancelled first (one open receipt per user).
     *
     * @throws ValidationException
     */
    public function receiptFor(PurchaseOrder $order, User $user): StockEvent
    {
        return DB::transaction(function () use ($order, $user) {
            $order = PurchaseOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $order->status->isAwaitingGoods()) {
                throw ValidationException::withMessages(['order' => 'Hanya pemesanan yang sudah dipesan dan belum selesai yang bisa diterima.']);
            }

            $draftKey = StockEvent::draftKey(StockEventType::RECEIPT, $user->id);
            $open = StockEvent::where('draft_type', $draftKey)->lockForUpdate()->first();

            if ($open) {
                if ($open->purchase_order_id === $order->id) {
                    return $open;
                }

                $free = $open->purchase_order_id === null
                    && ($open->supplier_id === null || $open->supplier_id === $order->supplier_id);

                if (! $free || ! $open->isDraft()) {
                    throw ValidationException::withMessages(['order' => 'Anda masih punya penerimaan '.$open->number.' yang belum selesai. Selesaikan atau batalkan dulu.']);
                }

                $open->update(['purchase_order_id' => $order->id, 'supplier_id' => $order->supplier_id]);

                return $open;
            }

            return StockEvent::create([
                'number' => StockEvent::nextNumber(StockEventType::RECEIPT),
                'type' => StockEventType::RECEIPT->value,
                'status' => StockEventStatus::DRAFT->value,
                'draft_type' => $draftKey,
                'user_id' => $user->id,
                'supplier_id' => $order->supplier_id,
                'purchase_order_id' => $order->id,
                'event_date' => today(),
            ]);
        });
    }

    /**
     * Number of lines, the estimated total of the priced lines and how many
     * lines have no price.
     *
     * @return array{lines: int, estimated_total: float, unpriced: int}
     */
    public function summary(PurchaseOrder $order): array
    {
        $items = $order->items()->get(['quantity', 'purchase_price']);

        return [
            'lines' => $items->count(),
            'estimated_total' => (float) $items->sum(fn (PurchaseOrderItem $item) => $item->quantity * (float) ($item->purchase_price ?? 0)),
            'unpriced' => $items->whereNull('purchase_price')->count(),
        ];
    }

    /**
     * The other open orders with a line of the product, to warn before it is
     * ordered twice.
     *
     * @return list<array{id: int, number: string, supplier: string|null, status: string, quantity: int, unit: string|null}>
     */
    public function openOrdersFor(int $productId, ?int $exceptOrderId = null): array
    {
        return PurchaseOrderItem::query()
            ->where('product_id', $productId)
            ->whereHas('order', fn ($query) => $query
                ->whereIn('status', PurchaseOrderStatus::openValues())
                ->when($exceptOrderId, fn ($query, $id) => $query->whereKeyNot($id)))
            ->with('order.supplier:id,name')
            ->orderBy('purchase_order_id')
            ->get()
            ->map(fn (PurchaseOrderItem $item) => [
                'id' => $item->order->id,
                'number' => $item->order->displayNumber(),
                'supplier' => $item->order->supplier?->name,
                'status' => $item->order->status->label(),
                'quantity' => $item->quantity,
                'unit' => $item->unit,
            ])
            ->values()
            ->all();
    }

    /**
     * The next number for an order dated $date, with its running number and
     * period. Call inside a DB transaction: the lock keeps two orders from
     * getting the same running number.
     *
     * @return array{number: string, sequence: int, sequence_period: string}
     */
    private function nextNumber(CarbonInterface $date): array
    {
        ['format' => $format, 'reset' => $reset] = $this->settings->numbering();
        $period = $reset->period($date);

        $sequence = (int) PurchaseOrder::where('sequence_period', $period)->lockForUpdate()->max('sequence');

        // A number taken already (e.g. after the format or reset changed) is
        // skipped.
        do {
            $sequence++;
            $number = $this->settings->render($format, $date, $sequence);
        } while (PurchaseOrder::where('number', $number)->exists());

        return ['number' => $number, 'sequence' => $sequence, 'sequence_period' => $period];
    }

    /**
     * The product's latest purchase price for a unit, or null when it has none.
     */
    private function estimatedPrice(Product $product, int $factor): ?float
    {
        $price = (float) $product->purchase_price;

        return $price > 0 ? round($price * $factor, 2) : null;
    }

    /**
     * The unit a line is ordered in, as saved on it: a package of the product
     * (active, or the line's own one kept as it is), or the base unit when
     * none is chosen.
     *
     * @return array{product_unit_id: int|null, unit: string|null, unit_factor: int}
     *
     * @throws ValidationException
     */
    private function lineUnit(?int $packageId, Product $product, ?PurchaseOrderItem $line): array
    {
        if ($packageId === null) {
            return ['product_unit_id' => null, 'unit' => $product->unit()->value('name'), 'unit_factor' => 1];
        }

        $package = ProductUnit::with('unit:id,name')
            ->whereKey($packageId)
            ->where('product_id', $product->id)
            ->where(fn ($query) => $query->where('is_active', true)->when($line?->product_unit_id, fn ($query, $id) => $query->orWhere('id', $id)))
            ->first();

        if (! $package) {
            throw ValidationException::withMessages(['product_unit_id' => 'Satuan tidak tersedia untuk produk ini. Pilih satuan lain.']);
        }

        return ['product_unit_id' => $package->id, 'unit' => $package->unit->name, 'unit_factor' => (int) $package->factor];
    }

    /**
     * @param  array{unit: string|null, unit_factor: int}  $unit
     *
     * @throws ValidationException
     */
    private function ensureQuantity(int $quantity, array $unit): void
    {
        if ($quantity < 1) {
            throw ValidationException::withMessages(['quantity' => 'Jumlah minimal 1.']);
        }

        if ($quantity * $unit['unit_factor'] > Product::MAX_STOCK) {
            throw ValidationException::withMessages([
                'quantity' => 'Jumlah maksimal '.number_format(intdiv(Product::MAX_STOCK, $unit['unit_factor']), 0, ',', '.').' '.$unit['unit'].'.',
            ]);
        }
    }

    /**
     * @throws ValidationException
     */
    private function ensureHasItems(PurchaseOrder $order, string $action): void
    {
        if (! $order->items()->exists()) {
            throw ValidationException::withMessages(['order' => 'Tambahkan minimal satu barang sebelum '.$action.'.']);
        }
    }

    /**
     * @throws ValidationException
     */
    private function ensureAdmin(User $user): void
    {
        if (! $this->isAdmin($user)) {
            throw ValidationException::withMessages(['order' => 'Hanya admin yang bisa melakukan ini.']);
        }
    }

    private function isAdmin(User $user): bool
    {
        return $user->role === UserRole::ADMIN;
    }

    /**
     * Lock the order row and check the actor may still change it: anyone a
     * draft; only an admin one waiting for approval or already ordered.
     * Completed, closed and cancelled orders are final. Call inside a DB
     * transaction.
     *
     * @throws ValidationException
     */
    private function lockEditable(PurchaseOrder $order, User $actor): PurchaseOrder
    {
        $locked = PurchaseOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();

        if (! $locked->status->isOpen()) {
            throw ValidationException::withMessages(['order' => 'Pemesanan ini sudah '.mb_strtolower($locked->status->label()).', tidak bisa diubah.']);
        }

        if ($locked->status !== PurchaseOrderStatus::DRAFT && ! $this->isAdmin($actor)) {
            throw ValidationException::withMessages(['order' => $locked->status === PurchaseOrderStatus::WAITING_APPROVAL
                ? 'Pemesanan ini sedang menunggu persetujuan admin, tidak bisa diubah.'
                : 'Pemesanan ini sudah dipesan; hanya admin yang bisa mengubahnya.']);
        }

        return $locked;
    }
}
