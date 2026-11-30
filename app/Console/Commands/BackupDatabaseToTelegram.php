<?php

namespace App\Console\Commands;

use App\Models\TelegramBackup;
use App\Services\TelegramSettings;
use DefStudio\Telegraph\Facades\Telegraph;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

class BackupDatabaseToTelegram extends Command
{
    protected $signature = 'backup:database-to-telegram';

    protected $description = 'Backup database ke file TAR.GZ dan kirim hasilnya ke channel Telegram.';

    public function handle(): int
    {
        $connectionName = config('database.default');
        $connection = config("database.connections.{$connectionName}");

        if (! in_array($connection['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            $this->error('Backup otomatis saat ini hanya mendukung database MySQL/MariaDB.');

            return self::FAILURE;
        }

        // Saved from the "Backup Telegram" page, or TELEGRAM_* from .env.
        $settings = app(TelegramSettings::class);
        $botToken = $settings->botToken();
        $chatId = $settings->chatId();

        if (blank($botToken) || blank($chatId)) {
            $this->error('Token bot dan chat ID Telegram belum diatur (menu Backup Telegram atau TELEGRAM_BOT_TOKEN/TELEGRAM_CHAT_ID di .env).');

            return self::FAILURE;
        }

        $backupDirectory = storage_path('app/backups/database');

        if (! is_dir($backupDirectory) && ! mkdir($backupDirectory, 0755, true)) {
            $this->error("Gagal membuat folder backup: {$backupDirectory}");

            return self::FAILURE;
        }

        $database = $connection['database'];
        $filenamePrefix = sprintf('%s_%s', $database, now()->format('Ymd_His'));
        $sqlFilename = $filenamePrefix.'.sql';
        $sqlPath = $backupDirectory.DIRECTORY_SEPARATOR.$sqlFilename;
        $archiveFilename = $filenamePrefix.'.tar.gz';
        $archivePath = $backupDirectory.DIRECTORY_SEPARATOR.$archiveFilename;

        try {
            return $this->dumpAndSend($connection, $botToken, $chatId, $backupDirectory, $sqlFilename, $sqlPath, $archiveFilename, $archivePath);
        } finally {
            // The dump and the archive are only needed until the archive is sent.
            // Remove them whatever happened, so they never pile up on disk (bug #16).
            foreach ([$sqlPath, $archivePath] as $path) {
                if (is_file($path) && ! unlink($path)) {
                    $this->warn("File sementara gagal dihapus: {$path}");
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $connection
     */
    private function dumpAndSend(
        array $connection,
        string $botToken,
        string $chatId,
        string $backupDirectory,
        string $sqlFilename,
        string $sqlPath,
        string $archiveFilename,
        string $archivePath,
    ): int {
        $database = $connection['database'];

        $process = new Process($this->buildDumpCommand($connection, $sqlPath));
        $process->setTimeout(600);
        $process->run();

        if (! $process->isSuccessful()) {
            $output = $process->getErrorOutput() ?: $process->getOutput();

            $this->error('Backup database gagal.');
            $this->line($output);
            $this->recordBackup($archiveFilename, TelegramBackup::STATUS_FAILED, error: 'Backup database gagal: '.trim($output));

            return self::FAILURE;
        }

        $archiveProcess = new Process([
            'tar',
            '-czf',
            $archivePath,
            '-C',
            $backupDirectory,
            '--',
            $sqlFilename,
        ]);
        $archiveProcess->setTimeout(600);
        $archiveProcess->run();

        if (! $archiveProcess->isSuccessful()) {
            $output = $archiveProcess->getErrorOutput() ?: $archiveProcess->getOutput();

            $this->error('Kompresi backup database gagal.');
            $this->line($output);
            $this->recordBackup($archiveFilename, TelegramBackup::STATUS_FAILED, error: 'Kompresi backup gagal: '.trim($output));

            return self::FAILURE;
        }

        $archiveSize = filesize($archivePath) ?: null;
        $appName = config('app.name', 'Apotek POS App');

        $response = Telegraph::bot($botToken)
            ->chat($chatId)
            ->message("[{$appName}] Backup database {$database} - ".now()->format('d/m/Y H:i:s'))
            ->document($archivePath, $archiveFilename)
            ->send();

        if ($response->telegraphError()) {
            $this->error('Gagal mengirim backup ke Telegram.');
            $this->line($response->body());
            $this->recordBackup($archiveFilename, TelegramBackup::STATUS_FAILED, $archiveSize, error: 'Gagal mengirim ke Telegram: '.$response->body());

            return self::FAILURE;
        }

        $this->recordBackup(
            $archiveFilename,
            TelegramBackup::STATUS_SENT,
            $archiveSize,
            $response->telegraphMessageId(),
            $response->json('result.document.file_id'),
        );

        $this->info("Backup database berhasil dikirim ke Telegram: {$archiveFilename}");

        return self::SUCCESS;
    }

    /**
     * Log the backup so the backup page can list it (the Bot API cannot list a
     * channel's history). A logging failure must never fail the backup itself.
     */
    private function recordBackup(
        string $filename,
        string $status,
        ?int $fileSize = null,
        ?int $messageId = null,
        ?string $fileId = null,
        ?string $error = null,
    ): void {
        try {
            TelegramBackup::query()->create([
                'filename' => $filename,
                'file_size' => $fileSize,
                'status' => $status,
                'telegram_message_id' => $messageId,
                'telegram_file_id' => $fileId,
                'error_message' => $error !== null ? mb_substr($error, 0, 2000) : null,
            ]);
        } catch (\Throwable $exception) {
            report($exception);
            $this->warn('Backup tidak tercatat di daftar backup Telegram: '.$exception->getMessage());
        }
    }

    /**
     * @param  array<string, mixed>  $connection
     * @return array<int, string>
     */
    private function buildDumpCommand(array $connection, string $backupPath): array
    {
        $command = [
            config('services.database_backup.mysqldump_path', 'mysqldump'),
            '--single-transaction',
            '--quick',
            '--routines',
            '--triggers',
            '--events',
            '--no-tablespaces',
            '--host='.$connection['host'],
            '--port='.(string) $connection['port'],
            '--user='.$connection['username'],
            '--result-file='.$backupPath,
        ];

        if (filled($connection['password'] ?? null)) {
            $command[] = '--password='.$connection['password'];
        }

        if (filled($connection['unix_socket'] ?? null)) {
            $command[] = '--socket='.$connection['unix_socket'];
        }

        $command[] = $connection['database'];

        return $command;
    }
}
