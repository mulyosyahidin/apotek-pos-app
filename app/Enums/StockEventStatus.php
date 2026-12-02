<?php

namespace App\Enums;

use App\Traits\EnumToArray;

enum StockEventStatus: string
{
    use EnumToArray;

    case DRAFT = 'draft';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';

    public static function labels(): array
    {
        return [
            self::DRAFT->value => 'Draft',
            self::COMPLETED->value => 'Selesai',
            self::CANCELLED->value => 'Dibatalkan',
        ];
    }
}
