<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Services\ReceiptRenderer;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * A sale's receipt for the cashier or admin: an HTML page the browser prints
 * (loaded in a hidden frame) or a PDF download. Both use the template of the
 * receipt printer chosen in Pengaturan.
 */
class ReceiptController extends Controller
{
    public function __construct(
        private readonly ReceiptRenderer $renderer,
    ) {}

    public function print(Transaction $transaction): Response
    {
        Gate::authorize('printReceipt', $transaction);

        return response($this->renderer->html($transaction), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function download(Transaction $transaction): Response
    {
        Gate::authorize('printReceipt', $transaction);

        return response($this->renderer->pdf($transaction), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$this->renderer->filename($transaction).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
