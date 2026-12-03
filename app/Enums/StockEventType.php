<?php

namespace App\Enums;

use App\Traits\EnumToArray;

enum StockEventType: string
{
    use EnumToArray;

    case RECEIPT = 'receipt';
    case STOCK_OPNAME = 'stock-opname';
    case STOCK_OUT = 'stock-out';

    /**
     * Prefix of the event number, e.g. PB-20261202-001, SO-20261203-001 or
     * BK-20261210-001.
     */
    public function prefix(): string
    {
        return match ($this) {
            self::RECEIPT => 'PB',
            self::STOCK_OPNAME => 'SO',
            self::STOCK_OUT => 'BK',
        };
    }

    public static function labels(): array
    {
        return [
            self::RECEIPT->value => 'Penerimaan Barang',
            self::STOCK_OPNAME->value => 'Stok Opname',
            self::STOCK_OUT->value => 'Barang Keluar',
        ];
    }
}
