<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Small Telegram Bot API client for the backup page. Error messages never
 * contain the bot token.
 */
class TelegramBotApi
{
    private const BASE_URL = 'https://api.telegram.org';

    /**
     * @return array{id: int, name: string, username: ?string}
     */
    public function getMe(string $token): array
    {
        $bot = $this->call($token, 'getMe');

        return [
            'id' => $bot['id'],
            'name' => $bot['first_name'] ?? '',
            'username' => $bot['username'] ?? null,
        ];
    }

    /**
     * @return array{id: int|string, title: string, type: ?string, username: ?string}
     */
    public function getChat(string $token, string $chatId): array
    {
        $chat = $this->call($token, 'getChat', ['chat_id' => $chatId]);

        return [
            'id' => $chat['id'],
            'title' => $chat['title']
                ?? trim(($chat['first_name'] ?? '').' '.($chat['last_name'] ?? ''))
                ?: ($chat['username'] ?? (string) $chat['id']),
            'type' => $chat['type'] ?? null,
            'username' => $chat['username'] ?? null,
        ];
    }

    /**
     * Download a file the bot has sent (Bot API getFile, up to 20 MB).
     */
    public function downloadFile(string $token, string $fileId): string
    {
        $file = $this->call($token, 'getFile', ['file_id' => $fileId]);

        if (blank($file['file_path'] ?? null)) {
            throw new RuntimeException('Telegram tidak mengembalikan file.');
        }

        try {
            $response = Http::timeout(60)->get(self::BASE_URL."/file/bot{$token}/{$file['file_path']}");
        } catch (ConnectionException) {
            throw new RuntimeException('Tidak dapat terhubung ke Telegram.');
        }

        if (! $response->successful()) {
            throw new RuntimeException('Telegram menolak permintaan unduhan (HTTP '.$response->status().').');
        }

        return $response->body();
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    private function call(string $token, string $method, array $parameters = []): array
    {
        try {
            $response = Http::timeout(10)->get(self::BASE_URL."/bot{$token}/{$method}", $parameters);
        } catch (ConnectionException) {
            throw new RuntimeException('Tidak dapat terhubung ke Telegram.');
        }

        if (! $response->json('ok')) {
            throw new RuntimeException($response->json('description') ?? 'Telegram menolak permintaan (HTTP '.$response->status().').');
        }

        return $response->json('result');
    }
}
