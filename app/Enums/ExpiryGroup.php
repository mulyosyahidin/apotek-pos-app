<?php

namespace App\Enums;

use App\Traits\EnumToArray;

/**
 * Where a batch with stock stands against its expiry and its supplier's
 * return deadline. The order of the cases is the order of the monitor page:
 * what can still be saved by a return comes first.
 */
enum ExpiryGroup: string
{
    use EnumToArray;

    case RETURN_DUE = 'return_due';
    case RETURN_PASSED = 'return_passed';
    case EXPIRED = 'expired';
    case UPCOMING = 'upcoming';

    public static function labels(): array
    {
        return [
            self::RETURN_DUE->value => 'Segera diretur',
            self::RETURN_PASSED->value => 'Lewat batas retur',
            self::EXPIRED->value => 'Sudah kedaluwarsa',
            self::UPCOMING->value => 'Akan datang',
        ];
    }

    /**
     * Whether a batch of this group without a follow-up is counted in the
     * menu badge.
     */
    public function needsAction(): bool
    {
        return $this !== self::UPCOMING;
    }
}
