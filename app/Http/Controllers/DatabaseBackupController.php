<?php

namespace App\Http\Controllers;

use App\Enums\DatabaseBackupStatus;
use App\Jobs\CreateDatabaseBackupJob;
use App\Models\DatabaseBackup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DatabaseBackupController extends Controller
{
    public function index(): Response
    {
        DatabaseBackup::failStaleBackups();

        $page = DatabaseBackup::query()
            ->latest()
            ->paginate($this->perPage());
        // Numbered over all pages, newest first.
        $first = ($page->currentPage() - 1) * $page->perPage();

        $backups = collect($page->items())
            ->values()
            ->map(fn (DatabaseBackup $backup, int $index) => [
                'id' => $backup->id,
                'number' => $first + $index + 1,
                'filename' => $backup->filename,
                'file_size' => $backup->file_size,
                'file_size_label' => $backup->file_size !== null
                    ? Number::fileSize($backup->file_size)
                    : null,
                'status' => $backup->status->value,
                'status_label' => $backup->status->label(),
                'created_at' => $backup->created_at?->toIso8601String(),
                'can_download' => $backup->isDownloadable(),
            ]);

        return Inertia::render('Backups/Index', [
            'items' => $backups,
            'meta' => [
                'current_page' => $page->currentPage(),
                'total_pages' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total_items' => $page->total(),
            ],
            // Over all backups, not only this page, so the page keeps polling.
            'hasInProgress' => DatabaseBackup::whereIn('status', [
                DatabaseBackupStatus::Pending->value,
                DatabaseBackupStatus::Processing->value,
            ])->exists(),
            'success' => session('success'),
            'error' => session('error'),
        ]);
    }

    public function store(): RedirectResponse
    {
        DatabaseBackup::failStaleBackups();

        $hasInProgress = DatabaseBackup::query()
            ->whereIn('status', [
                DatabaseBackupStatus::Pending,
                DatabaseBackupStatus::Processing,
            ])
            ->exists();

        if ($hasInProgress) {
            return redirect()
                ->route('backups.index')
                ->with('error', 'Backup masih diproses. Tunggu hingga selesai sebelum membuat backup baru.');
        }

        // Older backups are only removed by the job once this one has completed,
        // so a failed backup never leaves the app without any backup.
        $database = config('database.connections.'.config('database.default').'.database');
        $filename = sprintf('%s_%s.zip', $database, now()->format('Ymd_His'));
        $path = 'backups/database/'.$filename;

        $backup = DatabaseBackup::query()->create([
            'user_id' => auth()->id(),
            'filename' => $filename,
            'path' => $path,
            'status' => DatabaseBackupStatus::Pending,
        ]);

        CreateDatabaseBackupJob::dispatch($backup);

        return redirect()
            ->route('backups.index')
            ->with('success', 'Backup sedang diproses di latar belakang.');
    }

    public function download(DatabaseBackup $backup): StreamedResponse
    {
        abort_unless($backup->isDownloadable(), 404);

        return Storage::disk('local')->download($backup->path, $backup->filename);
    }
}
