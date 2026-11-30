<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Telegram backup bot settings. Values saved from the "Backup Telegram" page
 * (stored in the settings table, the token encrypted with APP_KEY) take
 * precedence; otherwise TELEGRAM_BOT_TOKEN / TELEGRAM_CHAT_ID from .env are used.
 */
class TelegramSettings
{
    public const BOT_TOKEN_KEY = 'telegram.bot_token';

    public const CHAT_ID_KEY = 'telegram.chat_id';

    public function botToken(): ?string
    {
        return $this->stored(self::BOT_TOKEN_KEY, encrypted: true)
            ?? $this->fromConfig('services.telegram.bot_token');
    }

    public function chatId(): ?string
    {
        return $this->stored(self::CHAT_ID_KEY)
            ?? $this->fromConfig('services.telegram.chat_id');
    }

    /**
     * Where the bot token comes from: 'app', 'env' or null when not set.
     */
    public function botTokenSource(): ?string
    {
        return $this->source(self::BOT_TOKEN_KEY, 'services.telegram.bot_token', encrypted: true);
    }

    /**
     * Where the chat id comes from: 'app', 'env' or null when not set.
     */
    public function chatIdSource(): ?string
    {
        return $this->source(self::CHAT_ID_KEY, 'services.telegram.chat_id');
    }

    /**
     * Last characters of the token, so the page can identify it without revealing it.
     */
    public function botTokenHint(): ?string
    {
        $token = $this->botToken();

        return $token !== null ? '…'.substr($token, -4) : null;
    }

    /**
     * Save the settings. A null token keeps the current one.
     */
    public function save(?string $botToken, string $chatId): void
    {
        if (filled($botToken)) {
            Setting::query()->updateOrCreate(
                ['key' => self::BOT_TOKEN_KEY],
                ['value' => Crypt::encryptString($botToken)],
            );
        }

        Setting::query()->updateOrCreate(
            ['key' => self::CHAT_ID_KEY],
            ['value' => $chatId],
        );
    }

    private function source(string $key, string $configKey, bool $encrypted = false): ?string
    {
        if ($this->stored($key, $encrypted) !== null) {
            return 'app';
        }

        return $this->fromConfig($configKey) !== null ? 'env' : null;
    }

    /**
     * Read a stored setting. Any failure (no settings table yet, database
     * unavailable, value encrypted with another APP_KEY) falls back to .env.
     */
    private function stored(string $key, bool $encrypted = false): ?string
    {
        try {
            $value = Setting::query()->where('key', $key)->value('value');

            if (blank($value)) {
                return null;
            }

            return $encrypted ? Crypt::decryptString($value) : $value;
        } catch (Throwable) {
            return null;
        }
    }

    private function fromConfig(string $key): ?string
    {
        $value = config($key);

        return filled($value) ? (string) $value : null;
    }
}
