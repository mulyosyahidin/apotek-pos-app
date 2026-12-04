<?php

namespace App\Enums;

use App\Traits\EnumToArray;

enum StockEventStatus: string
{
    use EnumToArray;

    case DRAFT = 'draft';
    // Goods receipt and stock out: entered by a cashier, waiting for an admin
    // to approve it (for a receipt, after filling in the purchase prices).
    case WAITING_APPROVAL = 'waiting_approval';
    // Stock opname only: counted and waiting for an admin to review it.
    case IN_REVIEW = 'in_review';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';

    public static function labels(): array
    {
        return [
            self::DRAFT->value => 'Draft',
            self::WAITING_APPROVAL->value => 'Menunggu Persetujuan',
            self::IN_REVIEW->value => 'Menunggu Review',
            self::COMPLETED->value => 'Selesai',
            self::CANCELLED->value => 'Dibatalkan',
        ];
    }
}
