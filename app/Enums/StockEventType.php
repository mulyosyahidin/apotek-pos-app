<?php

namespace App\Enums;

use App\Traits\EnumToArray;

enum StockEventType: string
{
    use EnumToArray;

    case RECEIPT = 'receipt';

    /**
     * Prefix of the event number, e.g. PB-20261202-001.
     */
    public function prefix(): string
    {
        return match ($this) {
            self::RECEIPT => 'PB',
        };
    }

    public static function labels(): array
    {
        return [
            self::RECEIPT->value => 'Penerimaan Barang',
        ];
    }
}
