<?php

namespace App\Enums;

use App\Traits\EnumToArray;

/**
 * Why stock leaves in a stock out event (Barang Keluar). One reason per event.
 */
enum StockOutReason: string
{
    use EnumToArray;

    case DISPOSAL = 'disposal';
    case DAMAGED = 'damaged';
    case LOST = 'lost';
    case INTERNAL_USE = 'internal-use';
    case OTHER = 'other';

    public static function labels(): array
    {
        return [
            self::DISPOSAL->value => 'Pemusnahan',
            self::DAMAGED->value => 'Rusak/Pecah',
            self::LOST->value => 'Hilang',
            self::INTERNAL_USE->value => 'Pemakaian Internal',
            self::OTHER->value => 'Lainnya',
        ];
    }

    public function label(): string
    {
        return self::labels()[$this->value];
    }

    /**
     * Whether the event needs the destruction details (method, responsible
     * pharmacist, witnesses) for its destruction report (berita acara).
     */
    public function needsDisposalRecord(): bool
    {
        return $this === self::DISPOSAL;
    }
}
