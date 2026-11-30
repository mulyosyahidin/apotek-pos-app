<?php

namespace App\Http\Controllers;

use App\Models\TelegramBackup;
use App\Services\TelegramBotApi;
use App\Services\TelegramSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Number;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TelegramBackupController extends Controller
{
    public function __construct(
        private readonly TelegramSettings $settings,
        private readonly TelegramBotApi $telegram,
    ) {}

    /**
     * History of the backups sent to Telegram.
     */
    public function index(): Response
    {
        return Inertia::render('TelegramBackups/Index', [
            'items' => TelegramBackup::query()
                ->latest('id')
                ->limit(60)
                ->get()
                ->map(fn (TelegramBackup $backup) => [
                    'id' => $backup->id,
                    'filename' => $backup->filename,
                    'file_size_label' => $backup->file_size !== null
                        ? Number::fileSize($backup->file_size)
                        : null,
                    'status' => $backup->status,
                    'error_message' => $backup->error_message,
                    'created_at' => $backup->created_at?->toIso8601String(),
                    'can_download' => $backup->isDownloadable(),
                ]),
            'success' => session('success'),
            'error' => session('error'),
        ]);
    }

    /**
     * Bot settings and information about the bot and the target chat.
     */
    public function settings(): Response
    {
        return Inertia::render('TelegramBackups/Settings', [
            'settings' => [
                'chat_id' => $this->settings->chatId(),
                'chat_id_source' => $this->settings->chatIdSource(),
                'bot_token_hint' => $this->settings->botTokenHint(),
                'bot_token_source' => $this->settings->botTokenSource(),
            ],
            // Asks Telegram, so it is loaded after the page has rendered.
            'botInfo' => Inertia::defer(fn () => $this->botInfo()),
            'success' => session('success'),
            'error' => session('error'),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'bot_token' => ['nullable', 'string', 'max:255', 'regex:/^\d+:[A-Za-z0-9_-]+$/'],
            'chat_id' => ['required', 'string', 'max:64', 'regex:/^(-?\d+|@[A-Za-z0-9_]{5,})$/'],
        ], [
            'bot_token.regex' => 'Format token bot tidak valid (contoh: 123456789:ABCdef...).',
            'chat_id.required' => 'Chat ID tidak boleh kosong.',
            'chat_id.regex' => 'Chat ID harus berupa angka (misalnya -1001234567890) atau @username channel.',
        ]);

        $newToken = filled($validated['bot_token'] ?? null) ? $validated['bot_token'] : null;
        $token = $newToken ?? $this->settings->botToken();

        if ($token === null) {
            throw ValidationException::withMessages([
                'bot_token' => 'Token bot belum diatur. Isi token bot dari @BotFather.',
            ]);
        }

        // Check both against Telegram before saving, so a typo is caught right away.
        try {
            $this->telegram->getMe($token);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages([
                'bot_token' => 'Token bot ditolak Telegram: '.$exception->getMessage(),
            ]);
        }

        try {
            $this->telegram->getChat($token, $validated['chat_id']);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages([
                'chat_id' => 'Bot tidak dapat mengakses chat ini: '.$exception->getMessage().'. Pastikan bot sudah ditambahkan ke channel/grup (sebagai admin untuk channel).',
            ]);
        }

        $this->settings->save($newToken, $validated['chat_id']);

        return redirect()
            ->route('telegram-backups.settings')
            ->with('success', 'Pengaturan bot Telegram berhasil disimpan.');
    }

    /**
     * Download a backup again from Telegram with its stored file id.
     */
    public function download(TelegramBackup $telegramBackup): StreamedResponse|RedirectResponse
    {
        abort_unless($telegramBackup->isDownloadable(), 404);

        $token = $this->settings->botToken();

        if ($token === null) {
            return $this->downloadFailed('Token bot belum diatur.');
        }

        try {
            $contents = $this->telegram->downloadFile($token, $telegramBackup->telegram_file_id);
        } catch (RuntimeException $exception) {
            return $this->downloadFailed($exception->getMessage());
        }

        return response()->streamDownload(function () use ($contents) {
            echo $contents;
        }, $telegramBackup->filename, ['Content-Type' => 'application/gzip']);
    }

    /**
     * @return array<string, mixed>
     */
    private function botInfo(): array
    {
        $token = $this->settings->botToken();
        $chatId = $this->settings->chatId();

        if ($token === null) {
            return ['configured' => false];
        }

        $info = ['configured' => true, 'bot' => null, 'bot_error' => null, 'chat' => null, 'chat_error' => null];

        try {
            $info['bot'] = $this->telegram->getMe($token);
        } catch (RuntimeException $exception) {
            $info['bot_error'] = $exception->getMessage();

            return $info;
        }

        if ($chatId === null) {
            $info['chat_error'] = 'Chat ID belum diatur.';

            return $info;
        }

        try {
            $info['chat'] = $this->telegram->getChat($token, $chatId);
        } catch (RuntimeException $exception) {
            $info['chat_error'] = $exception->getMessage();
        }

        return $info;
    }

    private function downloadFailed(string $reason): RedirectResponse
    {
        return redirect()
            ->route('telegram-backups.index')
            ->with('error', 'Backup Telegram tidak dapat diunduh. '.$reason);
    }
}
