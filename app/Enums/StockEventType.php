<?php

namespace App\Enums;

use App\Traits\EnumToArray;

enum StockEventType: string
{
    use EnumToArray;

    case RECEIPT = 'receipt';
    case STOCK_OPNAME = 'stock-opname';

    /**
     * Prefix of the event number, e.g. PB-20261202-001 or SO-20261203-001.
     */
    public function prefix(): string
    {
        return match ($this) {
            self::RECEIPT => 'PB',
            self::STOCK_OPNAME => 'SO',
        };
    }

    public static function labels(): array
    {
        return [
            self::RECEIPT->value => 'Penerimaan Barang',
            self::STOCK_OPNAME->value => 'Stok Opname',
        ];
    }
}
