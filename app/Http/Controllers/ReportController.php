<?php

namespace App\Http\Controllers;

use App\Exports\ReportsExport;
use App\Http\Controllers\Concerns\FiltersTransactionsByPeriod;
use App\Models\Transaction;
use App\Services\ReceiptRenderer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    use FiltersTransactionsByPeriod;

    private const STREAM_SECONDS = 60;

    private const STREAM_INTERVAL = 3;

    public function index(Request $request)
    {
        $period = $this->reportPeriod($request);
        ['time' => $time, 'start_date' => $startDate, 'end_date' => $endDate] = $period;

        return Inertia::render('Reports/Index', [
            'period' => $period,
            'timeAsText' => $this->timeAsText($time, $startDate, $endDate),
            ...$this->overviewSummary($time, $startDate, $endDate),
        ]);
    }

    /**
     * Server-sent events for the overview: pushes the summary whenever it
     * changes (a new sale, ...). The stream ends after a minute; the browser's
     * EventSource reconnects by itself, so a PHP worker is never held forever.
     */
    public function stream(Request $request): StreamedResponse
    {
        ['time' => $time, 'start_date' => $startDate, 'end_date' => $endDate] = $this->reportPeriod($request);
        // Do not hold the session while streaming.
        $request->session()->save();

        return response()->stream(function () use ($time, $startDate, $endDate) {
            set_time_limit(0);
            $deadline = time() + self::STREAM_SECONDS;
            $lastHash = null;

            while (time() < $deadline && ! connection_aborted()) {
                $summary = $this->overviewSummary($time, $startDate, $endDate);
                $hash = md5(json_encode($summary));

                if ($hash !== $lastHash) {
                    $lastHash = $hash;
                    echo "event: summary\ndata: ".json_encode($summary)."\n\n";
                } else {
                    echo ": ping\n\n";
                }

                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
                sleep(self::STREAM_INTERVAL);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache, no-store',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    private function overviewSummary(?string $time, ?string $startDate, ?string $endDate): array
    {
        $baseQuery = $this->filteredTransactionsQuery($time, $startDate, $endDate);

        return [
            'totalSales' => (float) (clone $baseQuery)->sum('total_price'),
            'salesTrend' => $this->salesTrend(clone $baseQuery, $time, $startDate, $endDate),
            'topProducts' => $this->topProducts($baseQuery),
        ];
    }

    public function transactions(Request $request)
    {
        $period = $this->reportPeriod($request);
        ['time' => $time, 'start_date' => $startDate, 'end_date' => $endDate] = $period;
        $searchQuery = $request->query('search');
        $reports = $this->applySearch(
            $this->filteredTransactionsQuery($time, $startDate, $endDate),
            $searchQuery,
        )
            ->with('cashier')
            ->latest()
            ->orderByDesc('id')
            ->paginate($this->perPage());

        return Inertia::render('Reports/Transactions', [
            'period' => $period,
            'timeAsText' => $this->timeAsText($time, $startDate, $endDate),
            'searchQuery' => $searchQuery,
            'items' => $reports->items(),
            'meta' => [
                'current_page' => $reports->currentPage(),
                'total_pages' => $reports->lastPage(),
                'per_page' => $reports->perPage(),
                'total_items' => $reports->total(),
            ],
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        // PhpSpreadsheet keeps worksheet cells in memory; ~30k rows needs more than 128M.
        ini_set('memory_limit', '512M');

        $time = $request->get('time');
        $startDate = $request->get('start_date');
        $endDate = $request->get('end_date');
        $searchQuery = $request->get('search');

        $query = $this->applySearch(
            $this->filteredTransactionsQuery($time, $startDate, $endDate),
            $searchQuery,
        )
            ->with('cashier')
            ->latest('id');

        $filename = 'laporan-penjualan-'.now()->format('Y-m-d-His').'.xlsx';

        return Excel::download(new ReportsExport($query), $filename);
    }

    public function show(Request $request, Transaction $transaction)
    {
        $this->loadTransactionDetails($transaction);
        // Safety net: every sale should already have a code (migration, sale).
        $transaction->ensurePublicCode();

        return Inertia::render('Reports/Show', [
            'transaction' => $transaction,
            'publicLink' => [
                'code' => $transaction->public_code,
                'active' => $transaction->hasActivePublicLink(),
                'url' => $transaction->publicUrl(),
            ],
            'success' => session('success'),
            'backUrl' => route('reports.transactions', $request->only([
                'time', 'start_date', 'end_date', 'search', 'per_page', 'page',
            ])),
        ]);
    }

    /**
     * Turn a sale's online receipt link off (e.g. sent to the wrong person)
     * or back on. The code stays the same, so a printed link works again
     * once it is turned back on.
     */
    public function updatePublicLink(Request $request, Transaction $transaction): RedirectResponse
    {
        $active = $request->validate(['active' => ['required', 'boolean']])['active'];

        $transaction->ensurePublicCode();
        $transaction->forceFill([
            'public_code_disabled_at' => filter_var($active, FILTER_VALIDATE_BOOLEAN) ? null : now(),
        ])->save();

        return back()->with('success', filter_var($active, FILTER_VALIDATE_BOOLEAN)
            ? 'Link nota online diaktifkan kembali.'
            : 'Link nota online dinonaktifkan.');
    }

    /**
     * Admin download kept for existing links; same receipt as receipts.download.
     */
    public function receipt(Transaction $transaction, ReceiptRenderer $renderer): Response
    {
        return response($renderer->pdf($transaction), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="nota-transaksi-'.$transaction->id.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function loadTransactionDetails(Transaction $transaction): void
    {
        // Keep historical product names available after a product is soft-deleted.
        $transaction->loadMissing([
            'items.product' => fn ($query) => $query->withTrashed(),
            'cashier',
        ]);
    }

    private function salesTrend(Builder $query, ?string $time, ?string $startDate, ?string $endDate): array
    {
        $range = $this->dateRange($time, $startDate, $endDate);
        $interval = match (true) {
            $time === '1', $time === '7' => 'hour',
            $time === '2', $time === '3', $time === '6' && $range && $range[0]->diffInDays($range[1]) < 31 => 'day',
            default => 'month',
        };
        // Transaction dates are stored in the application's local time.
        [$length, $format] = match ($interval) {
            'hour' => [13, 'Y-m-d H'],
            'day' => [10, 'Y-m-d'],
            'month' => [7, 'Y-m'],
        };
        $totals = $query->toBase()
            ->selectRaw('SUBSTR(date, 1, ?) as period, SUM(total_price) as sales, COUNT(*) as transactions', [$length])
            ->groupBy('period')
            ->orderBy('period')
            ->get()
            ->keyBy('period');

        if ($totals->isEmpty()) {
            return ['interval' => $interval, 'points' => []];
        }

        [$start, $end] = $range ?? [
            Carbon::createFromFormat('!Y-m', $totals->first()->period),
            Carbon::createFromFormat('!Y-m', $totals->last()->period),
        ];
        $points = [];

        for ($period = $start->startOf($interval); $period <= $end->endOfDay(); $period->add($interval, 1)) {
            $total = $totals->get($period->format($format));
            $points[] = [
                'period' => $period->format('Y-m-d\TH:i:s'),
                'sales' => (float) ($total->sales ?? 0),
                'transactions' => (int) ($total->transactions ?? 0),
            ];
        }

        return ['interval' => $interval, 'points' => $points];
    }

    private function topProducts(Builder $query): array
    {
        return DB::table('transaction_items')
            ->leftJoin('products', 'products.id', '=', 'transaction_items.product_id')
            ->whereIn('transaction_items.transaction_id', $query->select('id')->toBase())
            ->select(['transaction_items.product_id', 'products.name'])
            ->selectRaw('SUM(transaction_items.quantity) as quantity, SUM(transaction_items.price * transaction_items.quantity) as sales')
            ->groupBy('transaction_items.product_id', 'products.name')
            ->orderByDesc('quantity')
            ->orderBy('transaction_items.product_id')
            ->limit(10)
            ->get()
            ->map(fn ($product) => [
                'id' => $product->product_id,
                'name' => $product->name ?? 'Produk tanpa nama',
                'quantity' => (int) $product->quantity,
                'sales' => (float) $product->sales,
            ])
            ->all();
    }
}
