<?php

namespace App\Models;

use App\Enums\DatabaseBackupStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * @property DatabaseBackupStatus $status Cast by casts(); Larastan 2 does not read casts().
 */
class DatabaseBackup extends Model
{
    /**
     * A backup still pending or processing after this long is treated as stuck
     * (e.g. the queue worker died). The job itself times out after 15 minutes.
     */
    public const STALE_AFTER_MINUTES = 20;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'filename',
        'path',
        'status',
        'file_size',
        'error_message',
        'completed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DatabaseBackupStatus::class,
            'file_size' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isDownloadable(): bool
    {
        return $this->status === DatabaseBackupStatus::Completed
            && filled($this->path)
            && Storage::disk('local')->exists($this->path);
    }

    /**
     * Mark pending/processing backups that have not moved for too long as failed,
     * so a dead worker cannot block new backups forever.
     */
    public static function failStaleBackups(): int
    {
        return static::query()
            ->whereIn('status', [DatabaseBackupStatus::Pending, DatabaseBackupStatus::Processing])
            ->where('updated_at', '<', now()->subMinutes(self::STALE_AFTER_MINUTES))
            ->update([
                'status' => DatabaseBackupStatus::Failed,
                'error_message' => 'Backup tidak selesai dalam '.self::STALE_AFTER_MINUTES.' menit (proses latar belakang berhenti).',
                'updated_at' => now(),
            ]);
    }

    public function deleteFile(): void
    {
        if (filled($this->path) && Storage::disk('local')->exists($this->path)) {
            Storage::disk('local')->delete($this->path);
        }
    }
}
