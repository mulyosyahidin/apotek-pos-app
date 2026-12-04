<?php

namespace App\Http\Concerns;

use App\Enums\StockEventType;
use App\Enums\UserRole;
use App\Models\StockEvent;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Who may reach and change a goods receipt; shared by the controller and the
 * form requests that must check access before the input is validated.
 */
trait GuardsStockReceipt
{
    /**
     * A cashier may only open their own receipts: another user's is "not
     * found", so its existence is not revealed. An admin may open any.
     */
    protected function ensureVisible(StockEvent $stockEvent, Request $request): void
    {
        $this->ensureReceipt($stockEvent);

        $user = $request->user();

        abort_unless($user->role === UserRole::ADMIN || $stockEvent->user_id === $user->id, 404);
    }

    protected function ensureReceipt(StockEvent $stockEvent): void
    {
        abort_unless($stockEvent->type === StockEventType::RECEIPT->value, 404);
    }

    /**
     * A draft can be changed by anyone entering it; a receipt waiting for
     * approval only by an admin.
     */
    protected function ensureEditable(StockEvent $stockEvent, Request $request): void
    {
        if (! $stockEvent->isOpen()) {
            throw ValidationException::withMessages(['event' => 'Event ini sudah selesai atau dibatalkan, tidak bisa diubah.']);
        }

        if ($stockEvent->isWaitingApproval() && $request->user()->role !== UserRole::ADMIN) {
            throw ValidationException::withMessages(['event' => 'Penerimaan ini sudah diajukan dan menunggu persetujuan admin, tidak bisa diubah.']);
        }
    }
}
