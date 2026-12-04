<?php

namespace App\Services;

use App\Models\StockEvent;
use App\Models\StockOpnameItem;
use App\Models\User;
use Dompdf\Dompdf;
use Illuminate\Support\Collection;

/**
 * The printable count sheet of a stock opname: an HTML page the browser
 * prints, or an A4 PDF. It lists batch, expiry and an empty box for the
 * physical count, never the system stock (blind count).
 */
class StockOpnameSheetRenderer
{
    public function __construct(private readonly ReceiptRenderer $receipts) {}

    public function html(StockEvent $event, User $printedBy, bool $onlyUncounted = false, bool $forPdf = false): string
    {
        return view('stock-opnames.sheet', [
            'event' => $event,
            'lines' => $this->lines($event, $onlyUncounted),
            'onlyUncounted' => $onlyUncounted,
            // The app logo reads better on paper than the black receipt logo; fall back to it.
            'store' => $this->receipts->store('web_logo', 'receipt_logo'),
            'printedBy' => $printedBy->name,
            'printedAt' => now(),
            'forPdf' => $forPdf,
            'number' => fn ($value) => number_format((float) $value, 0, ',', '.'),
        ])->render();
    }

    public function pdf(StockEvent $event, User $printedBy, bool $onlyUncounted = false): string
    {
        $pdf = new Dompdf;
        $pdf->setPaper('A4');
        $pdf->loadHtml($this->html($event, $printedBy, $onlyUncounted, forPdf: true), 'UTF-8');
        $pdf->render();

        $canvas = $pdf->getCanvas();
        $canvas->page_text(24, $canvas->get_height() - 22, $event->number.' · Halaman {PAGE_NUM} / {PAGE_COUNT}', 'Helvetica', 7, [0.3, 0.4, 0.37]);

        return (string) $pdf->output();
    }

    /**
     * File name of the PDF, e.g. lembar-hitung-SO-20261203-001.pdf.
     */
    public function filename(StockEvent $event, bool $onlyUncounted = false): string
    {
        return 'lembar-hitung-'.$event->number.($onlyUncounted ? '-belum-dihitung' : '').'.pdf';
    }

    /**
     * The lines in the order of the opname page: product name, then expiry.
     *
     * @return Collection<int, StockOpnameItem>
     */
    private function lines(StockEvent $event, bool $onlyUncounted): Collection
    {
        return $event->opnameItems()
            ->with('product:id,name,unit_id', 'product.unit:id,name', 'product.packages.unit:id,name')
            ->when($onlyUncounted, fn ($query) => $query->whereNull('counted_stock'))
            ->get()
            ->sortBy(fn (StockOpnameItem $item) => [
                mb_strtolower((string) $item->product?->name),
                $item->product_id,
                $item->expire_date ?? '9999-12-31',
                $item->id,
            ])
            ->values();
    }
}
