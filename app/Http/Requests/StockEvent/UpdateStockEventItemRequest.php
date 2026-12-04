<?php

namespace App\Http\Requests\StockEvent;

use App\Models\StockEvent;
use App\Models\StockEventItem;

/**
 * The product of a line stays; delete the line to use another.
 */
class UpdateStockEventItemRequest extends StockEventItemRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        /** @var StockEvent $stockEvent */
        $stockEvent = $this->route('stockEvent');
        /** @var StockEventItem $item */
        $item = $this->route('item');

        abort_unless($item->stock_event_id === $stockEvent->id, 404);
    }
}
