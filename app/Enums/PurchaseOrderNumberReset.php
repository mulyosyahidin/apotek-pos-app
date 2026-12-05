<?php

namespace App\Enums;

use App\Traits\EnumToArray;
use Carbon\CarbonInterface;

/**
 * When the running number of the purchase order numbers starts again at 1.
 */
enum PurchaseOrderNumberReset: string
{
    use EnumToArray;

    case DAILY = 'daily';
    case MONTHLY = 'monthly';
    case YEARLY = 'yearly';
    case NEVER = 'never';

    public static function labels(): array
    {
        return [
            self::DAILY->value => 'Setiap hari',
            self::MONTHLY->value => 'Setiap bulan',
            self::YEARLY->value => 'Setiap tahun',
            self::NEVER->value => 'Tidak pernah',
        ];
    }

    public function label(): string
    {
        return self::labels()[$this->value];
    }

    /**
     * The period a date falls in, e.g. 2026-12 for monthly: orders of the
     * same period share one running number.
     */
    public function period(CarbonInterface $date): string
    {
        return match ($this) {
            self::DAILY => $date->format('Y-m-d'),
            self::MONTHLY => $date->format('Y-m'),
            self::YEARLY => $date->format('Y'),
            self::NEVER => 'all',
        };
    }
}
