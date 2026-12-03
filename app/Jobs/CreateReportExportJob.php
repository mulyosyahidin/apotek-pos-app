<?php

namespace App\Jobs;

use App\Enums\ReportExportStatus;
use App\Models\ReportExport;
use App\Services\SalesReportExporter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Builds a sales report workbook in the background and keeps it for
 * download: a long period ("Semua") takes too long for a web request.
 */
class CreateReportExportJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $tries = 1;

    public function __construct(public ReportExport $export) {}

    public function handle(SalesReportExporter $exporter): void
    {
        $this->export->update([
            'status' => ReportExportStatus::Processing,
            'error_message' => null,
            'started_at' => now(),
        ]);

        Storage::disk('local')->makeDirectory(ReportExport::DIRECTORY);

        $workbook = $exporter->export(
            $this->export->tab,
            $this->export->filters,
            $this->export->user->name ?? '-',
            $this->export->created_at ?? now(),
        );

        // Rows are streamed to the file, so memory does not grow with the period.
        $workbook->writeTo(Storage::disk('local')->path($this->export->path));

        if (! Storage::disk('local')->exists($this->export->path)) {
            throw new RuntimeException('File Excel tidak ditemukan setelah dibuat.');
        }

        $this->export->update([
            'status' => ReportExportStatus::Completed,
            'file_size' => Storage::disk('local')->size($this->export->path),
            'completed_at' => now(),
            'error_message' => null,
        ]);

        ReportExport::pruneOld();
    }

    public function failed(?Throwable $exception): void
    {
        $this->export->update([
            'status' => ReportExportStatus::Failed,
            'error_message' => $exception?->getMessage(),
        ]);

        $this->export->deleteFile();
    }
}
