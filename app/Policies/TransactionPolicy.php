<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Transaction;
use App\Models\User;

class TransactionPolicy
{
    /**
     * Admins print any receipt; a cashier only the receipts of their own sales.
     */
    public function printReceipt(User $user, Transaction $transaction): bool
    {
        return $user->role === UserRole::ADMIN
            || (int) $transaction->user_id === (int) $user->id;
    }
}
