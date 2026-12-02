<?php

namespace App\Enums;

use App\Traits\EnumToArray;

enum StockEventStatus: string
{
    use EnumToArray;

    case DRAFT = 'draft';
    // Stock opname only: counted and waiting for an admin to review it.
    case IN_REVIEW = 'in_review';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';

    public static function labels(): array
    {
        return [
            self::DRAFT->value => 'Draft',
            self::IN_REVIEW->value => 'Menunggu Review',
            self::COMPLETED->value => 'Selesai',
            self::CANCELLED->value => 'Dibatalkan',
        ];
    }
}
