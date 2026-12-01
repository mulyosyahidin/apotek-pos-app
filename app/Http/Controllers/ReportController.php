<?php

namespace App\Http\Controllers;

use App\Exports\ReportsExport;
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

class ReportController extends Controller
{
    public function index(Request $request)
    {
        $period = $this->reportPeriod($request);
        ['time' => $time, 'start_date' => $startDate, 'end_date' => $endDate] = $period;
        $baseQuery = $this->filteredTransactionsQuery($time, $startDate, $endDate);

        return Inertia::render('Reports/Index', [
            'period' => $period,
            'timeAsText' => $this->timeAsText($time, $startDate, $endDate),
            'totalSales' => (clone $baseQuery)->sum('total_price'),
            'salesTrend' => $this->salesTrend(clone $baseQuery, $time, $startDate, $endDate),
            'topProducts' => $this->topProducts($baseQuery),
        ]);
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

    private function reportPeriod(Request $request): array
    {
        return [
            'time' => $request->query('time') ?? '1',
            'start_date' => $request->query('start_date'),
            'end_date' => $request->query('end_date'),
        ];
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

    private function filteredTransactionsQuery(?string $time, ?string $startDate, ?string $endDate): Builder
    {
        $query = Transaction::query();

        if ($range = $this->dateRange($time, $startDate, $endDate)) {
            $query->whereBetween('date', [$range[0]->startOfDay(), $range[1]->endOfDay()]);
        }

        return $query;
    }

    private function dateRange(?string $time, ?string $startDate, ?string $endDate): ?array
    {
        $today = Carbon::today();

        return match ($time) {
            '1' => [$today, $today->copy()],
            '2' => [$today->copy()->startOfWeek(), $today->endOfWeek()],
            '3' => [$today->copy()->startOfMonth(), $today->endOfMonth()],
            '4' => [$today->copy()->startOfYear(), $today->endOfYear()],
            '6' => $this->customRange($startDate, $endDate),
            '7' => [Carbon::yesterday(), Carbon::yesterday()],
            default => null,
        };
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

    private function applySearch(Builder $query, ?string $searchQuery): Builder
    {
        return $query->when($searchQuery, function (Builder $query) use ($searchQuery) {
            $query->where(function (Builder $query) use ($searchQuery) {
                $query->where('customer_name', 'like', '%'.$searchQuery.'%')
                    ->orWhere('customer_phone_number', 'like', '%'.$searchQuery.'%');
            });
        });
    }

    /**
     * The custom date range as [start, end], or null when a date is missing or
     * not a valid Y-m-d date (bug #17). A reversed range is swapped.
     *
     * @return array{0: Carbon, 1: Carbon}|null
     */
    private function customRange(?string $startDate, ?string $endDate): ?array
    {
        $start = $this->parseDate($startDate);
        $end = $this->parseDate($endDate);

        if (! $start || ! $end) {
            return null;
        }

        return $start->lte($end) ? [$start, $end] : [$end, $start];
    }

    private function parseDate(?string $value): ?Carbon
    {
        if (blank($value)) {
            return null;
        }

        try {
            $date = Carbon::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }

        // Reject overflowing dates such as 2026-02-31.
        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }

    private function timeAsText(?string $time, ?string $startDate, ?string $endDate): string
    {
        return match ($time) {
            '1' => 'Hari Ini ('.Carbon::now()->format('d/m/Y').')',
            '2' => 'Minggu Ini ('.Carbon::now()->startOfWeek()->format('d/m/Y').' - '.Carbon::now()->endOfWeek()->format('d/m/Y').')',
            '3' => 'Bulan Ini ('.Carbon::now()->startOfMonth()->format('d/m/Y').' - '.Carbon::now()->endOfMonth()->format('d/m/Y').')',
            '4' => 'Tahun Ini ('.Carbon::now()->startOfYear()->format('d/m/Y').' - '.Carbon::now()->endOfYear()->format('d/m/Y').')',
            '5' => 'Semua Waktu',
            '6' => ($range = $this->customRange($startDate, $endDate))
                ? $range[0]->format('d/m/Y').' - '.$range[1]->format('d/m/Y')
                : 'Semua Waktu (rentang tanggal kosong atau tidak valid)',
            '7' => 'Kemarin ('.Carbon::yesterday()->format('d/m/Y').')',
            default => 'Semua Waktu',
        };
    }
}
