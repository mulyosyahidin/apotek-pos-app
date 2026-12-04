<?php

namespace App\Services;

use App\Enums\StockEventStatus;
use App\Models\StockEvent;
use App\Models\StockEventItem;
use App\Models\User;
use Dompdf\Dompdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The destruction report (Berita Acara Pemusnahan) of a stock out with
 * reason disposal: an HTML page the browser prints, or an A4 PDF. It lists
 * the destroyed batches without prices, how they were destroyed, and
 * signature boxes for the responsible pharmacist and the witnesses. An event
 * that is not completed yet is marked as a draft.
 */
class DisposalReportRenderer
{
    public function __construct(private readonly ReceiptRenderer $receipts) {}

    public function html(StockEvent $event, User $printedBy, bool $forPdf = false): string
    {
        $date = Carbon::parse($event->event_date)->locale('id');
        $disposal = $event->disposal ?? [];

        return view('stock-outs.disposal-report', [
            'event' => $event,
            'lines' => $this->lines($event),
            'disposal' => $disposal,
            'witnesses' => collect($disposal['witnesses'] ?? [])->filter(fn ($witness) => filled($witness['name'] ?? null))->values(),
            'dayName' => $date->translatedFormat('l'),
            'longDate' => $date->translatedFormat('j F Y'),
            'shortDate' => $date->format('d/m/Y'),
            'isDraft' => $event->status !== StockEventStatus::COMPLETED->value,
            // The app logo reads better on paper than the black receipt logo; fall back to it.
            'store' => $this->receipts->store('web_logo', 'receipt_logo'),
            'printedBy' => $printedBy->name,
            'printedAt' => now(),
            'forPdf' => $forPdf,
            'number' => fn ($value) => number_format((float) $value, 0, ',', '.'),
        ])->render();
    }

    public function pdf(StockEvent $event, User $printedBy): string
    {
        $pdf = new Dompdf;
        $pdf->setPaper('A4');
        $pdf->loadHtml($this->html($event, $printedBy, forPdf: true), 'UTF-8');
        $pdf->render();

        $canvas = $pdf->getCanvas();
        $canvas->page_text(24, $canvas->get_height() - 22, 'Berita Acara Pemusnahan '.$event->number.' · Halaman {PAGE_NUM} / {PAGE_COUNT}', 'Helvetica', 7, [0.3, 0.4, 0.37]);

        return (string) $pdf->output();
    }

    /**
     * File name of the PDF, e.g. berita-acara-pemusnahan-BK-20261210-001.pdf.
     */
    public function filename(StockEvent $event): string
    {
        return 'berita-acara-pemusnahan-'.$event->number.'.pdf';
    }

    /**
     * The lines in the order of the stock out page: product name, then expiry.
     *
     * @return Collection<int, StockEventItem>
     */
    private function lines(StockEvent $event): Collection
    {
        return $event->items()
            ->with('product:id,name,unit_id', 'product.unit:id,name')
            ->get()
            ->sortBy(fn (StockEventItem $item) => [
                mb_strtolower((string) $item->product?->name),
                $item->product_id,
                $item->expire_date ?? '9999-12-31',
                $item->id,
            ])
            ->values();
    }
}
