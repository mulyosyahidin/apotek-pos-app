<?php

namespace App\Http\Concerns;

use App\Enums\StockEventType;
use App\Enums\UserRole;
use App\Models\StockEvent;
use Illuminate\Http\Request;

/**
 * Who may reach a stock out; shared by the controller and the form requests
 * that must check access before the input is validated.
 */
trait GuardsStockOut
{
    /**
     * A cashier may only open their own stock outs: another user's is "not
     * found", so its existence is not revealed. An admin may open any.
     */
    protected function ensureVisible(StockEvent $stockEvent, Request $request): void
    {
        $this->ensureStockOut($stockEvent);

        $user = $request->user();

        abort_unless($user->role === UserRole::ADMIN || $stockEvent->user_id === $user->id, 404);
    }

    protected function ensureStockOut(StockEvent $stockEvent): void
    {
        abort_unless($stockEvent->type === StockEventType::STOCK_OUT->value, 404);
    }
}
