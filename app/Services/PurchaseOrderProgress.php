<?php

namespace App\Services;

use App\Enums\PurchaseOrderStatus;
use App\Enums\StockEventStatus;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockEvent;
use App\Models\StockEventItem;
use Illuminate\Support\Collection;

/**
 * What came in for a purchase order and what is still to come. Receipt lines
 * count towards the order line of the same product (an order has one line
 * per product), in base units; only completed receipts have come in.
 */
class PurchaseOrderProgress
{
    /**
     * Base units received per product by the order's completed receipts.
     *
     * @return Collection<int, int> product_id => base units
     */
    public function received(PurchaseOrder $order): Collection
    {
        return $this->baseQuantities(
            StockEventItem::query()->whereHas('event', fn ($query) => $query
                ->where('purchase_order_id', $order->id)
                ->where('status', StockEventStatus::COMPLETED->value)),
        );
    }

    /**
     * Base units per product in one receipt.
     *
     * @return Collection<int, int> product_id => base units
     */
    public function inReceipt(StockEvent $event): Collection
    {
        return $this->baseQuantities(StockEventItem::query()->where('stock_event_id', $event->id));
    }

    /**
     * Each order line with what was ordered, received and is still to come,
     * in base units; $current (an open receipt of the order) is counted
     * separately, as what it is about to receive.
     *
     * @return Collection<int, array{item: PurchaseOrderItem, ordered: int, received: int, in_receipt: int, remaining: int}>
     */
    public function lines(PurchaseOrder $order, ?StockEvent $current = null): Collection
    {
        $received = $this->received($order);
        $inReceipt = $current && $current->isOpen() ? $this->inReceipt($current) : collect();

        return $order->items()->with('product.unit:id,name')->orderBy('id')->get()
            ->map(function (PurchaseOrderItem $item) use ($received, $inReceipt) {
                $ordered = $item->baseQuantity();
                $got = (int) $received->get($item->product_id, 0);
                $coming = (int) $inReceipt->get($item->product_id, 0);

                return [
                    'item' => $item,
                    'ordered' => $ordered,
                    'received' => $got,
                    'in_receipt' => $coming,
                    'remaining' => max(0, $ordered - $got - $coming),
                ];
            });
    }

    /**
     * Set the status of an order that is waiting for goods from what came
     * in: completed once every line is received in full, partially received
     * once anything came in, else ordered. Call with the order locked.
     */
    public function refreshStatus(PurchaseOrder $order): void
    {
        if (! $order->status->isAwaitingGoods()) {
            return;
        }

        $received = $this->received($order);
        $items = $order->items()->get();

        $complete = $items->isNotEmpty() && $items->every(
            fn (PurchaseOrderItem $item) => (int) $received->get($item->product_id, 0) >= $item->baseQuantity(),
        );

        $status = match (true) {
            $complete => PurchaseOrderStatus::COMPLETED,
            $received->sum() > 0 => PurchaseOrderStatus::PARTIALLY_RECEIVED,
            default => PurchaseOrderStatus::ORDERED,
        };

        if ($status !== $order->status) {
            $order->update([
                'status' => $status,
                'completed_at' => $status === PurchaseOrderStatus::COMPLETED ? now() : null,
            ]);
        }
    }

    /**
     * Whether any receipt of the order was completed.
     */
    public function hasReceipts(PurchaseOrder $order): bool
    {
        return $order->receipts()->where('status', StockEventStatus::COMPLETED->value)->exists();
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<StockEventItem>  $query
     * @return Collection<int, int>
     */
    private function baseQuantities($query): Collection
    {
        return $query
            ->selectRaw('product_id, SUM(quantity * unit_factor) as base_quantity')
            ->groupBy('product_id')
            ->pluck('base_quantity', 'product_id')
            ->map(fn ($quantity) => (int) $quantity);
    }
}
