<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\FiltersTransactionsByPeriod;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * "Transaksi Saya": the signed-in user's own sales, with the same period
 * filter and search as the admin report but no totals in rupiah, charts or
 * export. Lets a cashier look up a sale and reprint an old receipt.
 */
class CashierTransactionController extends Controller
{
    use FiltersTransactionsByPeriod;

    public function index(Request $request)
    {
        $period = $this->reportPeriod($request);
        ['time' => $time, 'start_date' => $startDate, 'end_date' => $endDate] = $period;
        $searchQuery = $request->query('search');
        $transactions = $this->applySearch(
            $this->filteredTransactionsQuery($time, $startDate, $endDate),
            $searchQuery,
        )
            ->where('user_id', $request->user()->id)
            ->latest()
            ->orderByDesc('id')
            ->paginate($this->perPage());

        return Inertia::render('CashierTransactions/Index', [
            'period' => $period,
            'timeAsText' => $this->timeAsText($time, $startDate, $endDate),
            'searchQuery' => $searchQuery,
            'items' => $transactions->items(),
            'meta' => [
                'current_page' => $transactions->currentPage(),
                'total_pages' => $transactions->lastPage(),
                'per_page' => $transactions->perPage(),
                'total_items' => $transactions->total(),
            ],
        ]);
    }

    public function show(Request $request, Transaction $transaction)
    {
        Gate::authorize('printReceipt', $transaction);

        // Keep historical product names available after a product is soft-deleted.
        $transaction->loadMissing([
            'items.product' => fn ($query) => $query->withTrashed(),
            'cashier',
        ]);

        return Inertia::render('CashierTransactions/Show', [
            'transaction' => $transaction,
            'backUrl' => route('my-transactions.index', $request->only([
                'time', 'start_date', 'end_date', 'search', 'per_page', 'page',
            ])),
        ]);
    }
}
