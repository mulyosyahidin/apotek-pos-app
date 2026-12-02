<?php

namespace App\Services;

use App\Models\Setting;
use Throwable;

/**
 * Expiry monitoring settings, stored in the settings table.
 */
class ExpirySettings
{
    public const DEFAULT_RETURN_DAYS_KEY = 'expiry.default_return_days';

    /**
     * Return deadline, in days before expiry, of suppliers that have none of
     * their own. A missing, unreadable or out of range setting falls back to
     * ExpiryMonitor::DEFAULT_RETURN_DAYS.
     */
    public function defaultReturnDays(): int
    {
        try {
            $value = Setting::query()->where('key', self::DEFAULT_RETURN_DAYS_KEY)->value('value');
        } catch (Throwable) {
            $value = null;
        }

        $days = filter_var($value, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0, 'max_range' => ExpiryMonitor::MAX_RETURN_DAYS],
        ]);

        return $days === false ? ExpiryMonitor::DEFAULT_RETURN_DAYS : $days;
    }

    public function saveDefaultReturnDays(int $days): void
    {
        Setting::query()->updateOrCreate(['key' => self::DEFAULT_RETURN_DAYS_KEY], ['value' => (string) $days]);
    }
}
