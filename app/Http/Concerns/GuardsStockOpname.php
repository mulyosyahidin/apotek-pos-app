<?php

namespace App\Http\Concerns;

use App\Enums\StockEventType;
use App\Enums\UserRole;
use App\Models\StockEvent;
use App\Models\StockOpnameItem;
use Illuminate\Http\Request;

/**
 * Who may reach a stock opname; shared by the controller and the form requests
 * that must check access before the input is validated.
 */
trait GuardsStockOpname
{
    protected function ensureOpname(StockEvent $stockEvent): void
    {
        abort_unless($stockEvent->type === StockEventType::STOCK_OPNAME->value, 404);
    }

    /**
     * A cashier may only open their own opnames: another user's is "not
     * found", so its existence is not revealed. An admin may open any.
     */
    protected function ensureVisible(StockEvent $stockEvent, Request $request): void
    {
        $this->ensureOpname($stockEvent);
        abort_unless($this->canSee($stockEvent, $request), 404);
    }

    protected function canSee(StockEvent $stockEvent, Request $request): bool
    {
        $user = $request->user();

        return $user->role === UserRole::ADMIN || $stockEvent->user_id === $user->id;
    }

    protected function ensureLine(StockEvent $stockEvent, StockOpnameItem $item, Request $request): void
    {
        $this->ensureVisible($stockEvent, $request);
        abort_unless($item->stock_event_id === $stockEvent->id, 404);
    }
}
