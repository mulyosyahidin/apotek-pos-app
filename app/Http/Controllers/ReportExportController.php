<?php

namespace App\Http\Controllers;

use App\Enums\ReportExportStatus;
use App\Jobs\CreateReportExportJob;
use App\Models\ReportExport;
use App\Services\SalesReportExporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Excel exports of the sales report, made by a queued job: the export dialog
 * of the report pages starts one and lists the history (JSON).
 */
class ReportExportController extends Controller
{
    public function __construct(private readonly SalesReportExporter $exporter) {}

    public function index(): JsonResponse
    {
        ReportExport::failStaleExports();

        $exports = ReportExport::query()
            ->with('user:id,name')
            ->latest('id')
            ->limit(ReportExport::KEEP)
            ->get();

        return response()->json([
            'items' => $exports->map(fn (ReportExport $export) => $this->exportData($export))->values(),
            'hasInProgress' => $exports->contains(fn (ReportExport $export) => $export->isInProgress()),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        ReportExport::failStaleExports();

        $tab = $this->exporter->tab($request->input('tab'));
        $filters = $this->exporter->filters($tab, $request->input());

        // The same export already queued: do not build it twice.
        $duplicate = ReportExport::query()
            ->where('tab', $tab)
            ->whereIn('status', ReportExportStatus::inProgress())
            ->get()
            ->contains(fn (ReportExport $export) => $export->filters == $filters);

        if ($duplicate) {
            return response()->json([
                'message' => 'Export dengan filter yang sama masih diproses. Tunggu hingga selesai.',
            ], 409);
        }

        $filename = $this->exporter->filename($tab, now());

        $export = ReportExport::query()->create([
            'user_id' => $request->user()->id,
            'tab' => $tab,
            'filters' => $filters,
            'period_text' => $this->exporter->periodText($filters),
            'filename' => $filename,
            // The unique prefix keeps two exports of the same second apart.
            'path' => ReportExport::DIRECTORY.'/'.uniqid().'-'.$filename,
            'status' => ReportExportStatus::Pending,
        ]);

        CreateReportExportJob::dispatch($export);

        return response()->json([
            'message' => 'Export sedang diproses di latar belakang.',
            'item' => $this->exportData($export->load('user:id,name')),
        ], 201);
    }

    public function download(ReportExport $export): StreamedResponse
    {
        abort_unless($export->isDownloadable(), 404);

        return Storage::disk('local')->download($export->path, $export->filename);
    }

    /**
     * "45 dtk", "2 mnt 5 dtk", "1 jam 3 mnt", or null without a duration.
     */
    private function durationLabel(?int $seconds): ?string
    {
        if ($seconds === null) {
            return null;
        }

        if ($seconds < 1) {
            return '< 1 dtk';
        }

        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $rest = $seconds % 60;

        return match (true) {
            $hours > 0 => $hours.' jam'.($minutes > 0 ? ' '.$minutes.' mnt' : ''),
            $minutes > 0 => $minutes.' mnt'.($rest > 0 ? ' '.$rest.' dtk' : ''),
            default => $rest.' dtk',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function exportData(ReportExport $export): array
    {
        return [
            'id' => $export->id,
            'tab_label' => SalesReportExporter::TAB_LABELS[$export->tab] ?? $export->tab,
            'period_text' => $export->period_text,
            'details' => collect($this->exporter->filterDetails($export->tab, $export->filters))
                ->map(fn (array $detail) => $detail[0].': '.$detail[1])
                ->implode(' · '),
            'filename' => $export->filename,
            'file_size_label' => $export->file_size !== null ? Number::fileSize($export->file_size) : null,
            'duration_label' => $this->durationLabel($export->durationSeconds()),
            'status' => $export->status->value,
            'status_label' => $export->status->label(),
            'error_message' => $export->error_message,
            'user_name' => $export->user?->name,
            'created_at' => $export->created_at?->toIso8601String(),
            'can_download' => $export->isDownloadable(),
        ];
    }
}
