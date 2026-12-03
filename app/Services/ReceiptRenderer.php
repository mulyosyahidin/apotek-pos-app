<?php

namespace App\Services;

use App\Enums\ReceiptPaperSize;
use App\Models\Transaction;
use App\Support\MaskName;
use Dompdf\Dompdf;
use Dompdf\Frame;
use Illuminate\Support\Facades\Storage;

/**
 * Renders a sale's receipt with the template of the receipt printer chosen
 * in Pengaturan: as HTML for the browser to print, or as a PDF.
 */
class ReceiptRenderer
{
    /**
     * Thermal PDFs are first laid out on a page this tall (about 2.8 m), then
     * rendered again at the height the content needed.
     */
    private const MEASURE_HEIGHT_POINTS = 8000;

    public function __construct(
        private readonly StoreSettings $settings,
    ) {}

    public function paperSize(): ReceiptPaperSize
    {
        return $this->settings->paperSize();
    }

    public function html(Transaction $transaction, bool $forPdf = false): string
    {
        return view($this->paperSize()->view(), $this->viewData($transaction, $forPdf))->render();
    }

    public function pdf(Transaction $transaction): string
    {
        $paperSize = $this->paperSize();
        $html = $this->html($transaction, forPdf: true);

        if (! $paperSize->isThermal()) {
            $pdf = $this->dompdf($html, $paperSize->sheetPaper());
            $canvas = $pdf->getCanvas();
            $canvas->page_text(26, $canvas->get_height() - 23, 'Halaman {PAGE_NUM} / {PAGE_COUNT}', 'Helvetica', 8, [0.3, 0.4, 0.37]);

            return (string) $pdf->output();
        }

        // A receipt roll has no fixed length: measure where the body ends,
        // then render once more on a page exactly that tall.
        $width = (float) $paperSize->paperWidthPoints();
        $height = 0.0;

        $this->dompdf($html, [0, 0, $width, self::MEASURE_HEIGHT_POINTS], function (Frame $frame) use (&$height) {
            if ($frame->get_node()->nodeName === 'body') {
                $height = max($height, (float) $frame->get_position('y') + $frame->get_margin_height());
            }
        });

        $pdf = $this->dompdf($html, [0, 0, $width, max(ceil($height), 100)]);

        return (string) $pdf->output();
    }

    /**
     * File name of the receipt PDF, e.g. nota-INV-20261201-00123.pdf.
     */
    public function filename(Transaction $transaction): string
    {
        return 'nota-'.$transaction->invoice_number.'.pdf';
    }

    /**
     * @param  string|array<int, float|int>  $paper
     */
    private function dompdf(string $html, string|array $paper, ?callable $onEndFrame = null): Dompdf
    {
        $pdf = new Dompdf;
        $pdf->setPaper($paper);

        if ($onEndFrame !== null) {
            $pdf->setCallbacks([['event' => 'end_frame', 'f' => $onEndFrame]]);
        }

        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();

        return $pdf;
    }

    /**
     * @return array<string, mixed>
     */
    private function viewData(Transaction $transaction, bool $forPdf): array
    {
        // Keep historical product names available after a product is soft-deleted.
        $transaction->loadMissing([
            'items.product' => fn ($query) => $query->withTrashed(),
            'cashier',
            'paymentMethod',
        ]);

        // Safety net: every sale should already have a code (migration, sale).
        $transaction->ensurePublicCode();

        return [
            'transaction' => $transaction,
            'store' => $this->store('receipt_logo'),
            'paperSize' => $this->paperSize(),
            'forPdf' => $forPdf,
            'publicUrl' => $transaction->publicUrlLabel(),
            ...$this->formatters(),
        ];
    }

    /**
     * The online receipt page (/n/<code>), which anyone with the link can
     * open: the customer's name is masked and the phone number left out.
     */
    public function publicHtml(Transaction $transaction, bool $forPdf = false): string
    {
        $transaction->loadMissing(['items.product' => fn ($query) => $query->withTrashed(), 'paymentMethod']);

        return view('receipts.public', [
            'transaction' => $transaction,
            // The colour app logo suits a screen better than the black
            // receipt logo; fall back to the receipt logo.
            'store' => $this->store('web_logo', 'receipt_logo'),
            'customerName' => MaskName::mask($transaction->customer_name),
            'forPdf' => $forPdf,
            // Relative, so it works on whichever domain serves the page.
            'downloadPath' => '/n/'.$transaction->public_code.'/pdf',
            ...$this->formatters(),
        ])->render();
    }

    /**
     * The online receipt page as an A4 PDF: same layout and template as
     * the page, not the thermal receipt.
     */
    public function publicPdf(Transaction $transaction): string
    {
        return (string) $this->dompdf($this->publicHtml($transaction, forPdf: true), 'A4')->output();
    }

    /**
     * @return array{name: string, address: ?string, logo: ?string}
     */
    public function store(string ...$logoImages): array
    {
        $logo = null;

        foreach ($logoImages as $image) {
            $logo ??= $this->logoDataUri($image);
        }

        return [
            'name' => $this->settings->name() ?? (string) config('app.name'),
            'address' => $this->settings->address(),
            'logo' => $logo,
        ];
    }

    /**
     * @return array{rupiah: \Closure(mixed): string, number: \Closure(mixed): string}
     */
    private function formatters(): array
    {
        return [
            'rupiah' => fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.'),
            'number' => fn ($value) => number_format((float) $value, 0, ',', '.'),
        ];
    }

    /**
     * A store image inlined as a data URI, which both the browser and Dompdf
     * (without remote access) can read, on any domain.
     */
    private function logoDataUri(string $image): ?string
    {
        $path = $this->settings->imagePath($image);

        if ($path === null) {
            return null;
        }

        $disk = Storage::disk('local');
        $mime = $disk->mimeType($path) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode((string) $disk->get($path));
    }
}
