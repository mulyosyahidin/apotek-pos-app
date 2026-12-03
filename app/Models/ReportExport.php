<?php

namespace App\Models;

use App\Enums\ReportExportStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * @property ReportExportStatus $status Cast by casts(); Larastan 2 does not read casts().
 * @property array<string, mixed> $filters Cast by casts().
 * @property \Illuminate\Support\Carbon|null $started_at Cast by casts().
 * @property \Illuminate\Support\Carbon|null $completed_at Cast by casts().
 */
class ReportExport extends Model
{
    public const DIRECTORY = 'exports/reports';

    /**
     * An export still pending or processing after this long is treated as
     * stuck (e.g. the queue worker died). The job itself times out after 15
     * minutes.
     */
    public const STALE_AFTER_MINUTES = 20;

    /** Exports kept in the history; older ones (and their files) are removed. */
    public const KEEP = 20;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'tab',
        'filters',
        'period_text',
        'filename',
        'path',
        'status',
        'file_size',
        'error_message',
        'started_at',
        'completed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ReportExportStatus::class,
            'filters' => 'array',
            'file_size' => 'integer',
            'started_at' => 'datetime',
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

    public function isInProgress(): bool
    {
        return in_array($this->status, ReportExportStatus::inProgress(), true);
    }

    /**
     * How long the job ran, in seconds: from its start until the file was
     * made, or until it failed. Null while it runs or when it never started.
     */
    public function durationSeconds(): ?int
    {
        $end = match ($this->status) {
            ReportExportStatus::Completed => $this->completed_at,
            ReportExportStatus::Failed => $this->updated_at,
            default => null,
        };

        if ($this->started_at === null || $end === null) {
            return null;
        }

        return max(0, (int) $this->started_at->diffInSeconds($end));
    }

    public function isDownloadable(): bool
    {
        return $this->status === ReportExportStatus::Completed
            && filled($this->path)
            && Storage::disk('local')->exists($this->path);
    }

    /**
     * Mark pending/processing exports that have not moved for too long as
     * failed, so a dead worker does not leave them "in progress" forever.
     */
    public static function failStaleExports(): int
    {
        return static::query()
            ->whereIn('status', ReportExportStatus::inProgress())
            ->where('updated_at', '<', now()->subMinutes(self::STALE_AFTER_MINUTES))
            ->update([
                'status' => ReportExportStatus::Failed,
                'error_message' => 'Export tidak selesai dalam '.self::STALE_AFTER_MINUTES.' menit (proses latar belakang berhenti).',
                'updated_at' => now(),
            ]);
    }

    /**
     * Remove the finished exports beyond the newest KEEP, with their files.
     */
    public static function pruneOld(): void
    {
        $keepFrom = static::query()->latest('id')->skip(self::KEEP - 1)->value('id');

        if ($keepFrom === null) {
            return;
        }

        static::query()
            ->where('id', '<', $keepFrom)
            ->whereNotIn('status', ReportExportStatus::inProgress())
            ->each(function (ReportExport $export) {
                $export->deleteFile();
                $export->delete();
            });
    }

    public function deleteFile(): void
    {
        if (filled($this->path) && Storage::disk('local')->exists($this->path)) {
            Storage::disk('local')->delete($this->path);
        }
    }
}
