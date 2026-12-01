<?php

namespace App\Http\Controllers;

use App\Models\TelegramBackup;
use App\Services\TelegramBotApi;
use App\Services\TelegramSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Number;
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

    private function downloadFailed(string $reason): RedirectResponse
    {
        return redirect()
            ->route('telegram-backups.index')
            ->with('error', 'Backup Telegram tidak dapat diunduh. '.$reason);
    }
}
