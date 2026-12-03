<?php

namespace App\Http\Controllers;

use App\Models\CustomerType;
use App\Models\PaymentMethod;
use App\Models\Transaction;
use App\Services\StockOpnameSalesGuard;
use App\Services\StoreSettings;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PosController extends Controller
{
    public function index(Request $request, StoreSettings $settings, StockOpnameSalesGuard $opnameGuard)
    {
        $lastSale = Transaction::query()
            ->where('user_id', $request->user()->id)
            ->with('paymentMethod:id,gives_change')
            ->latest('id')
            ->first(['id', 'date', 'total_price', 'paid_amount', 'change_amount', 'payment_method_id', 'payment_method_name']);

        return Inertia::render('Pos/Index', [
            // The types the cashier can pick; the default one is preselected.
            'customerTypes' => CustomerType::active()->ordered()->get(['id', 'name', 'is_default']),
            // The methods the cashier can pick; the default one is preselected.
            'paymentMethods' => PaymentMethod::active()->ordered()->get(['id', 'name', 'is_default', 'gives_change']),
            // An open stock opname that holds back sales: shown as a banner.
            'stockOpnameBlock' => $opnameGuard->activeBlock(),
            'receiptSettings' => [
                'show_print_dialog' => $settings->showPrintDialog(),
                'paper_size' => $settings->paperSize()->value,
            ],
            // This cashier's latest sale: right after saving, the one just
            // made, shown in the success dialog and the "Nota terakhir" bar.
            'lastSale' => $lastSale ? [
                'id' => $lastSale->id,
                'invoice_number' => $lastSale->invoice_number,
                'date' => $lastSale->date,
                'total' => (float) $lastSale->total_price,
                'paid' => $lastSale->paid_amount !== null ? (float) $lastSale->paid_amount : null,
                'change' => $lastSale->change_amount !== null ? (float) $lastSale->change_amount : null,
                'payment_label' => $lastSale->paymentLabel(),
                'shows_change' => $lastSale->showsChange(),
            ] : null,
        ]);
    }
}
