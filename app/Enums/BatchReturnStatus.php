<?php

namespace App\Enums;

use App\Traits\EnumToArray;

/**
 * Return follow-up of a batch. A batch without one is not followed up yet.
 */
enum BatchReturnStatus: string
{
    use EnumToArray;

    case SUBMITTED = 'submitted';
    case NOT_RETURNABLE = 'not_returnable';

    public static function labels(): array
    {
        return [
            self::SUBMITTED->value => 'Sudah diajukan ke PBF',
            self::NOT_RETURNABLE->value => 'Tidak bisa diretur',
        ];
    }
}
