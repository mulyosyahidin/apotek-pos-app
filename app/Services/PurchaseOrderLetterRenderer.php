<?php

namespace App\Services;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use Dompdf\Dompdf;
use Illuminate\Support\Collection;

/**
 * The order letter (Surat Pesanan) of a purchase order: an HTML page the
 * browser prints, or an A4 PDF. It names the goods, units and quantities
 * without prices, and is signed by the pharmacist picked when ordering.
 * Only an order that was ordered has one (it needs its number); a cancelled
 * one is marked as such.
 */
class PurchaseOrderLetterRenderer
{
    public function __construct(private readonly ReceiptRenderer $receipts) {}

    public function html(PurchaseOrder $order, User $printedBy, bool $forPdf = false): string
    {
        $order->loadMissing('supplier.regency:id,name');
        $date = $order->order_date->copy()->locale('id');

        return view('purchase-orders.letter', [
            'order' => $order,
            'lines' => $this->lines($order),
            'supplier' => $order->supplier,
            'longDate' => $date->translatedFormat('j F Y'),
            'isCancelled' => $order->status === PurchaseOrderStatus::CANCELLED,
            // The app logo reads better on paper than the black receipt logo; fall back to it.
            'store' => $this->receipts->store('web_logo', 'receipt_logo'),
            'printedBy' => $printedBy->name,
            'printedAt' => now(),
            'forPdf' => $forPdf,
            'number' => fn ($value) => number_format((float) $value, 0, ',', '.'),
        ])->render();
    }

    public function pdf(PurchaseOrder $order, User $printedBy): string
    {
        $pdf = new Dompdf;
        $pdf->setPaper('A4');
        $pdf->loadHtml($this->html($order, $printedBy, forPdf: true), 'UTF-8');
        $pdf->render();

        $canvas = $pdf->getCanvas();
        $canvas->page_text(24, $canvas->get_height() - 22, 'Surat Pesanan '.$order->number.' · Halaman {PAGE_NUM} / {PAGE_COUNT}', 'Helvetica', 7, [0.3, 0.4, 0.37]);

        return (string) $pdf->output();
    }

    /**
     * File name of the PDF, e.g. surat-pesanan-001-SP-APT-XII-2026.pdf (the
     * slashes of a number are not allowed in a file name).
     */
    public function filename(PurchaseOrder $order): string
    {
        $number = trim((string) preg_replace('/[^A-Za-z0-9\-_.]+/', '-', (string) $order->number), '-');

        return 'surat-pesanan-'.$number.'.pdf';
    }

    /**
     * The lines in the order they were added, as on the order page.
     *
     * @return Collection<int, PurchaseOrderItem>
     */
    private function lines(PurchaseOrder $order): Collection
    {
        return $order->items()
            ->with('product:id,name,unit_id', 'product.unit:id,name')
            ->orderBy('id')
            ->get();
    }
}
