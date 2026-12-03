<?php

namespace App\Http\Controllers;

use App\Exports\ReportInfo;
use App\Exports\SalesReportExport;
use App\Exports\Sheets\DailyRecapSheet;
use App\Exports\Sheets\ProductSalesSheet;
use App\Exports\Sheets\SummarySheet;
use App\Exports\Sheets\TransactionItemsSheet;
use App\Exports\Sheets\TransactionsSheet;
use App\Http\Controllers\Concerns\FiltersTransactionsByPeriod;
use App\Models\CustomerType;
use App\Models\Product_group;
use App\Models\Transaction;
use App\Services\ReceiptRenderer;
use App\Services\SalesReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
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

    // Best sellers shown on the overview; the rest are in the "Selengkapnya" dialog.
    private const TOP_PRODUCTS = 5;

    // How best sellers can be ranked: units sold (default) or sales total.
    private const TOP_PRODUCT_SORTS = ['quantity', 'sales'];

    // Days per page of the daily recap: a month fits on one page.
    private const DAILY_PER_PAGE = 31;

    // Exports per report tab; a missing tab exports the transactions, as before.
    private const EXPORT_TABS = [
        'overview' => 'ringkasan',
        'daily' => 'rekap-harian',
        'products' => 'penjualan-produk',
        'transactions' => 'transaksi',
    ];

    public function __construct(private readonly SalesReport $report) {}

    public function index(Request $request)
    {
        $period = $this->reportPeriod($request);
        ['time' => $time, 'start_date' => $startDate, 'end_date' => $endDate] = $period;

        return Inertia::render('Reports/Index', [
            'period' => $period,
            ...$this->overviewSummary($time, $startDate, $endDate),
        ]);
    }

    /**
     * Server-sent events for the overview: pushes the summary whenever it
     * changes (a new sale, a new day, ...). The stream ends after a minute;
     * the browser's EventSource reconnects by itself, so a PHP worker is never
     * held forever. The summary is only computed again when the sales table
     * or the date changed, not on every tick.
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
            $lastFingerprint = null;

            while (time() < $deadline && ! connection_aborted()) {
                $fingerprint = $this->salesFingerprint();
                $sent = false;

                if ($fingerprint !== $lastFingerprint) {
                    $lastFingerprint = $fingerprint;
                    $summary = $this->overviewSummary($time, $startDate, $endDate);
                    $hash = md5(json_encode($summary));

                    if ($hash !== $lastHash) {
                        $lastHash = $hash;
                        $sent = true;
                        echo "event: summary\ndata: ".json_encode($summary)."\n\n";
                    }
                }

                if (! $sent) {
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

    /**
     * Changes when a sale is added or removed, or the day changes ("today"
     * then means another day).
     */
    private function salesFingerprint(): string
    {
        $sales = DB::table('transactions')->selectRaw('MAX(id) as last_id, COUNT(*) as total')->first();

        return Carbon::today()->toDateString().'|'.($sales->last_id ?? 0).'|'.($sales->total ?? 0);
    }

    private function overviewSummary(?string $time, ?string $startDate, ?string $endDate): array
    {
        $baseQuery = $this->filteredTransactionsQuery($time, $startDate, $endDate);
        $summary = $this->report->summary($baseQuery);
        $comparisonRange = $this->comparisonRange($time, $startDate, $endDate);

        return [
            // Sent with the live updates too: "Hari Ini" changes at midnight.
            'timeAsText' => $this->timeAsText($time, $startDate, $endDate),
            'totalSales' => $summary['sales'],
            'summary' => $summary,
            'comparison' => $comparisonRange ? [
                'text' => $this->rangeText($comparisonRange),
                'summary' => $this->report->summary(Transaction::query()->whereBetween('date', $comparisonRange)),
            ] : null,
            // To check the cash drawer and the QRIS / bank balances.
            'paymentMethods' => $this->report->salesByPaymentMethod($baseQuery),
            'salesTrend' => $this->salesTrend(clone $baseQuery, $time, $startDate, $endDate),
            // Both rankings, so the overview can switch between them without a request.
            'topProducts' => $this->topProducts($baseQuery, 'quantity'),
            'topProductsBySales' => $this->topProducts($baseQuery, 'sales'),
            'topProductsTotal' => $this->report->productSalesTotals($this->report->productSales($baseQuery, countTransactions: false))['rows'],
        ];
    }

    /**
     * Every product sold in the period, best sellers first, a page at a time
     * (JSON for the "Selengkapnya" dialog of the overview).
     */
    public function topProductsPage(Request $request): JsonResponse
    {
        ['time' => $time, 'start_date' => $startDate, 'end_date' => $endDate] = $this->reportPeriod($request);

        $sort = in_array($request->query('sort'), self::TOP_PRODUCT_SORTS, true) ? $request->query('sort') : 'quantity';

        $products = $this->report->productSales($this->filteredTransactionsQuery($time, $startDate, $endDate), [], $sort, false)
            ->paginate($this->perPage());

        return response()->json([
            'items' => collect($products->items())
                ->values()
                ->map(fn ($product, $index) => $this->topProductData($product) + [
                    'rank' => $products->firstItem() + $index,
                ]),
            'meta' => [
                'current_page' => $products->currentPage(),
                'total_pages' => $products->lastPage(),
                'per_page' => $products->perPage(),
                'total_items' => $products->total(),
            ],
        ]);
    }

    /**
     * Sales per day of the period: transactions, units, sales, average and
     * sales per customer type, with the totals of the whole period.
     */
    public function daily(Request $request)
    {
        $period = $this->reportPeriod($request);
        ['time' => $time, 'start_date' => $startDate, 'end_date' => $endDate] = $period;

        $recap = $this->report->dailyRecap(
            $this->filteredTransactionsQuery($time, $startDate, $endDate),
            $this->dateRange($time, $startDate, $endDate),
        );

        $total = count($recap['rows']);
        $lastPage = max(1, (int) ceil($total / self::DAILY_PER_PAGE));
        $page = min($lastPage, max(1, (int) filter_var($request->query('page'), FILTER_VALIDATE_INT, ['options' => ['default' => 1]])));

        return Inertia::render('Reports/Daily', [
            'period' => $period,
            'timeAsText' => $this->timeAsText($time, $startDate, $endDate),
            'types' => $recap['types'],
            'methods' => $recap['methods'],
            'rows' => array_slice($recap['rows'], ($page - 1) * self::DAILY_PER_PAGE, self::DAILY_PER_PAGE),
            'totals' => $recap['totals'],
            'meta' => [
                'current_page' => $page,
                'total_pages' => $lastPage,
                'per_page' => self::DAILY_PER_PAGE,
                'total_items' => $total,
            ],
        ]);
    }

    /**
     * Sales per product (and unit), by default of medicines only.
     */
    public function products(Request $request)
    {
        $period = $this->reportPeriod($request);
        ['time' => $time, 'start_date' => $startDate, 'end_date' => $endDate] = $period;
        $filters = $this->productFilters($request);

        $query = $this->report->productSales(
            $this->productTransactionsQuery($time, $startDate, $endDate, $filters),
            $filters,
            $filters['sort'],
        );
        // paginate() adds a limit to the query it runs on; the totals need all rows.
        $products = (clone $query)->paginate($this->perPage());

        return Inertia::render('Reports/Products', [
            'period' => $period,
            'timeAsText' => $this->timeAsText($time, $startDate, $endDate),
            'filters' => $filters,
            'totals' => $this->report->productSalesTotals($query),
            'items' => collect($products->items())->map(fn ($row) => $this->report->productRow($row))->values(),
            'meta' => [
                'current_page' => $products->currentPage(),
                'total_pages' => $products->lastPage(),
                'per_page' => $products->perPage(),
                'total_items' => $products->total(),
            ],
            'productTypes' => SalesReport::PRODUCT_TYPES,
            'sorts' => SalesReport::PRODUCT_SORTS,
            'productGroups' => Product_group::orderBy('name')->get(['id', 'name']),
            'customerTypes' => CustomerType::ordered()->get(['id', 'name']),
        ]);
    }

    public function transactions(Request $request)
    {
        $period = $this->reportPeriod($request);
        ['time' => $time, 'start_date' => $startDate, 'end_date' => $endDate] = $period;
        $searchQuery = $request->query('search');
        $query = $this->applySearch(
            $this->filteredTransactionsQuery($time, $startDate, $endDate),
            $searchQuery,
        );
        $reports = (clone $query)
            ->with('cashier')
            ->latest()
            ->orderByDesc('id')
            ->paginate($this->perPage());

        return Inertia::render('Reports/Transactions', [
            'period' => $period,
            'timeAsText' => $this->timeAsText($time, $startDate, $endDate),
            'searchQuery' => $searchQuery,
            'summary' => $this->report->summary($query),
            'items' => $reports->items(),
            'meta' => [
                'current_page' => $reports->currentPage(),
                'total_pages' => $reports->lastPage(),
                'per_page' => $reports->perPage(),
                'total_items' => $reports->total(),
            ],
        ]);
    }

    /**
     * Excel workbook of the report tab the admin is on, with its filters.
     */
    public function export(Request $request): BinaryFileResponse
    {
        // PhpSpreadsheet keeps every cell in memory, about 8 KB per row: 2026's
        // 22.5k sales plus 37k sale lines took 467 MB. The sale lines sheet is
        // capped (TransactionItemsSheet::MAX_ROWS); the sales sheet is not.
        ini_set('memory_limit', '768M');

        // The same default period as the pages ("Hari Ini"), not all time.
        $period = $this->reportPeriod($request);
        ['time' => $time, 'start_date' => $startDate, 'end_date' => $endDate] = $period;
        $tab = array_key_exists((string) $request->query('tab'), self::EXPORT_TABS) ? (string) $request->query('tab') : 'transactions';

        $periodDetails = [
            ['Periode', $this->timeAsText($time, $startDate, $endDate)],
        ];
        $created = ['Dibuat', now()->format('d/m/Y H:i').' oleh '.$request->user()->name];
        $info = fn (array $details = []) => new ReportInfo([...$periodDetails, ...$details, $created]);
        $transactions = $this->filteredTransactionsQuery($time, $startDate, $endDate);

        $sheets = match ($tab) {
            'overview' => $this->overviewSheets($transactions, $time, $startDate, $endDate, $info),
            'daily' => [new DailyRecapSheet($info(), $this->report->dailyRecap($transactions, $this->dateRange($time, $startDate, $endDate)))],
            'products' => [$this->productSalesSheet($request, $time, $startDate, $endDate, $info)],
            default => $this->transactionSheets($transactions, $request->query('search'), $info),
        };

        $filename = 'laporan-penjualan-'.self::EXPORT_TABS[$tab].'-'.now()->format('Y-m-d-His').'.xlsx';

        return Excel::download(new SalesReportExport($sheets), $filename);
    }

    /**
     * @param  Builder<Transaction>  $transactions
     * @param  callable(array<int, array{0: string, 1: string}>=): ReportInfo  $info
     * @return list<object>
     */
    private function overviewSheets(Builder $transactions, ?string $time, ?string $startDate, ?string $endDate, callable $info): array
    {
        $comparisonRange = $this->comparisonRange($time, $startDate, $endDate);
        $comparison = $comparisonRange ? Transaction::query()->whereBetween('date', $comparisonRange) : null;

        return [
            new SummarySheet(
                $info($comparisonRange ? [['Pembanding', $this->rangeText($comparisonRange)]] : []),
                $this->report->summary($transactions),
                $comparison ? $this->report->summary($comparison) : null,
                $this->report->salesByCustomerType($transactions),
                $comparison ? $this->report->salesByCustomerType($comparison) : [],
                $this->report->salesByPaymentMethod($transactions),
                $comparison ? $this->report->salesByPaymentMethod($comparison) : [],
            ),
            new DailyRecapSheet($info(), $this->report->dailyRecap($transactions, $this->dateRange($time, $startDate, $endDate))),
            new ProductSalesSheet(
                $info([['Jenis', SalesReport::PRODUCT_TYPES['all']]]),
                $this->report,
                $this->report->productSales($transactions, ['type' => 'all']),
            ),
            ...$this->transactionSheets($transactions, null, $info),
        ];
    }

    /**
     * @param  callable(array<int, array{0: string, 1: string}>=): ReportInfo  $info
     */
    private function productSalesSheet(Request $request, ?string $time, ?string $startDate, ?string $endDate, callable $info): ProductSalesSheet
    {
        $filters = $this->productFilters($request);
        $details = [['Jenis', SalesReport::PRODUCT_TYPES[$filters['type']]]];

        if ($filters['group']) {
            $details[] = ['Grup Produk', (string) Product_group::withTrashed()->find($filters['group'])?->name];
        }

        if ($filters['customer_type']) {
            $details[] = ['Tipe Pembeli', (string) CustomerType::find($filters['customer_type'])?->name];
        }

        if ($filters['search']) {
            $details[] = ['Nama Produk', $filters['search']];
        }

        $details[] = ['Urutan', SalesReport::PRODUCT_SORTS[$filters['sort']]];

        return new ProductSalesSheet(
            $info($details),
            $this->report,
            $this->report->productSales(
                $this->productTransactionsQuery($time, $startDate, $endDate, $filters),
                $filters,
                $filters['sort'],
            ),
        );
    }

    /**
     * @param  Builder<Transaction>  $transactions
     * @param  callable(array<int, array{0: string, 1: string}>=): ReportInfo  $info
     * @return list<object>
     */
    private function transactionSheets(Builder $transactions, ?string $searchQuery, callable $info): array
    {
        $transactions = $this->applySearch($transactions, $searchQuery);
        $details = filled($searchQuery) ? [['Pencarian', $searchQuery]] : [];

        return [
            new TransactionsSheet($info($details), $transactions, $this->report->summary($transactions)),
            TransactionItemsSheet::forTransactions($info($details), $transactions),
        ];
    }

    /**
     * The filters of the sales per product page, invalid values dropped.
     *
     * @return array{type: string, group: int|null, customer_type: int|null, search: string|null, sort: string}
     */
    private function productFilters(Request $request): array
    {
        $id = fn (string $key) => filter_var($request->query($key), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
        $search = trim((string) $request->query('search'));

        return [
            'type' => array_key_exists((string) $request->query('type'), SalesReport::PRODUCT_TYPES) ? (string) $request->query('type') : 'obat',
            'group' => $id('group'),
            'customer_type' => $id('customer_type'),
            'search' => $search !== '' ? $search : null,
            'sort' => array_key_exists((string) $request->query('sort'), SalesReport::PRODUCT_SORTS) ? (string) $request->query('sort') : 'sales',
        ];
    }

    /**
     * @param  array{customer_type: int|null}  $filters
     * @return Builder<Transaction>
     */
    private function productTransactionsQuery(?string $time, ?string $startDate, ?string $endDate, array $filters): Builder
    {
        return $this->filteredTransactionsQuery($time, $startDate, $endDate)
            ->when($filters['customer_type'], fn (Builder $query, int $type) => $query->where('customer_type_id', $type));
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
            'paymentMethod',
        ]);
    }

    private function salesTrend(Builder $query, ?string $time, ?string $startDate, ?string $endDate): array
    {
        $range = $this->dateRange($time, $startDate, $endDate);
        $interval = match (true) {
            $time === '1', $time === '7' => 'hour',
            // A custom range of a single day shows its hours, like "Hari Ini".
            $time === '6' && $range && $range[0]->isSameDay($range[1]) => 'hour',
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

    /**
     * @param  Builder<Transaction>  $query
     */
    private function topProducts(Builder $query, string $sort): array
    {
        return $this->report->productSales($query, [], $sort, false)
            ->limit(self::TOP_PRODUCTS)
            ->get()
            ->map(fn ($product) => $this->topProductData($product))
            ->all();
    }

    /**
     * @return array{id: int|null, name: string, unit: string, group: string|null, quantity: int, sales: float}
     */
    private function topProductData(object $product): array
    {
        return [
            'id' => $product->product_id,
            'name' => $product->name ?? 'Produk tanpa nama',
            'unit' => $product->unit,
            'group' => $product->group_name,
            'quantity' => (int) $product->quantity,
            'sales' => (float) $product->sales,
        ];
    }
}
