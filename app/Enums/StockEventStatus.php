<?php

namespace App\Enums;

use App\Traits\EnumToArray;

enum StockEventStatus: string
{
    use EnumToArray;

    case DRAFT = 'draft';
    // Goods receipt only: entered by a cashier, waiting for an admin to fill in
    // the purchase prices and approve it.
    case WAITING_APPROVAL = 'waiting_approval';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';

    public static function labels(): array
    {
        return [
            self::DRAFT->value => 'Draft',
            self::WAITING_APPROVAL->value => 'Menunggu Persetujuan',
            self::COMPLETED->value => 'Selesai',
            self::CANCELLED->value => 'Dibatalkan',
        ];
    }
}
