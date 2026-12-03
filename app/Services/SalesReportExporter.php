<?php

namespace App\Services;

use App\Exports\ReportInfo;
use App\Exports\SalesReportExport;
use App\Exports\Sheets\DailyRecapSheet;
use App\Exports\Sheets\ProductSalesSheet;
use App\Exports\Sheets\ReportSheet;
use App\Exports\Sheets\SummarySheet;
use App\Exports\Sheets\TransactionItemsSheet;
use App\Exports\Sheets\TransactionsSheet;
use App\Http\Controllers\Concerns\FiltersTransactionsByPeriod;
use App\Models\CustomerType;
use App\Models\Product_group;
use App\Models\Transaction;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * The Excel workbook of a sales report tab, built from the tab's period and
 * filters (the query string of the report page). Used by the queued export
 * (CreateReportExportJob), so it never reads the current request.
 */
class SalesReportExporter
{
    use FiltersTransactionsByPeriod;

    /** Report tabs that can be exported, with their name in the file name. */
    public const TABS = [
        'overview' => 'ringkasan',
        'daily' => 'rekap-harian',
        'products' => 'penjualan-produk',
        'transactions' => 'transaksi',
    ];

    public const TAB_LABELS = [
        'overview' => 'Overview',
        'daily' => 'Rekap Harian',
        'products' => 'Penjualan Obat',
        'transactions' => 'Transaksi',
    ];

    private const PERIOD_KEYS = ['time', 'start_date', 'end_date'];

    /** The filters each tab uses besides the period. */
    private const TAB_FILTERS = [
        'overview' => [],
        'daily' => [],
        'products' => ['type', 'group', 'customer_type', 'search', 'sort'],
        'transactions' => ['search'],
    ];

    public function __construct(private readonly SalesReport $report) {}

    /**
     * The tab to export; a missing or unknown tab exports the transactions.
     */
    public function tab(mixed $tab): string
    {
        return array_key_exists((string) $tab, self::TABS) ? (string) $tab : 'transactions';
    }

    /**
     * The period and the filters of the tab from a query string, other keys
     * and empty values dropped. The period defaults to "Hari Ini", as on the
     * report pages.
     *
     * @param  array<string, mixed>  $query
     * @return array<string, string>
     */
    public function filters(string $tab, array $query): array
    {
        $filters = ['time' => '1'];

        foreach ([...self::PERIOD_KEYS, ...self::TAB_FILTERS[$tab]] as $key) {
            $value = $query[$key] ?? null;

            if (is_scalar($value) && trim((string) $value) !== '') {
                $filters[$key] = trim((string) $value);
            }
        }

        return $filters;
    }

    /**
     * @param  array<string, string>  $filters
     */
    public function periodText(array $filters): string
    {
        return $this->timeAsText($filters['time'] ?? '1', $filters['start_date'] ?? null, $filters['end_date'] ?? null);
    }

    public function filename(string $tab, CarbonInterface $createdAt): string
    {
        return 'laporan-penjualan-'.self::TABS[$tab].'-'.$createdAt->format('Y-m-d-His').'.xlsx';
    }

    /**
     * The tab's filters besides the period, as label and value pairs (for
     * the sheets and the export history).
     *
     * @param  array<string, string>  $filters
     * @return list<array{0: string, 1: string}>
     */
    public function filterDetails(string $tab, array $filters): array
    {
        if ($tab === 'transactions') {
            return filled($filters['search'] ?? null) ? [['Pencarian', $filters['search']]] : [];
        }

        if ($tab !== 'products') {
            return [];
        }

        $productFilters = $this->report->productFilters($filters);
        $details = [['Jenis', SalesReport::PRODUCT_TYPES[$productFilters['type']]]];

        if ($productFilters['group']) {
            $details[] = ['Grup Produk', (string) Product_group::withTrashed()->find($productFilters['group'])?->name];
        }

        if ($productFilters['customer_type']) {
            $details[] = ['Tipe Pembeli', (string) CustomerType::find($productFilters['customer_type'])?->name];
        }

        if ($productFilters['search']) {
            $details[] = ['Nama Produk', $productFilters['search']];
        }

        $details[] = ['Urutan', SalesReport::PRODUCT_SORTS[$productFilters['sort']]];

        return $details;
    }

    /**
     * @param  array<string, string>  $filters
     */
    public function export(string $tab, array $filters, string $createdBy, CarbonInterface $createdAt): SalesReportExport
    {
        $time = $filters['time'] ?? '1';
        $startDate = $filters['start_date'] ?? null;
        $endDate = $filters['end_date'] ?? null;

        $periodDetails = [['Periode', $this->timeAsText($time, $startDate, $endDate)]];
        $created = ['Dibuat', $createdAt->format('d/m/Y H:i').' oleh '.$createdBy];
        $info = fn (array $details = []) => new ReportInfo([...$periodDetails, ...$details, $created]);
        $transactions = $this->filteredTransactionsQuery($time, $startDate, $endDate);
        $details = $this->filterDetails($tab, $filters);

        $sheets = match ($tab) {
            'overview' => $this->overviewSheets($transactions, $time, $startDate, $endDate, $info),
            'daily' => [new DailyRecapSheet($info(), $this->report->dailyRecap($transactions, $this->dateRange($time, $startDate, $endDate)))],
            'products' => [$this->productSalesSheet($filters, $time, $startDate, $endDate, $info($details))],
            default => $this->transactionSheets($transactions, $filters['search'] ?? null, $info($details)),
        };

        return new SalesReportExport($sheets);
    }

    /**
     * @param  Builder<Transaction>  $transactions
     * @param  callable(array<int, array{0: string, 1: string}>=): ReportInfo  $info
     * @return list<ReportSheet>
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
            ...$this->transactionSheets($transactions, null, $info()),
        ];
    }

    /**
     * @param  array<string, string>  $filters
     */
    private function productSalesSheet(array $filters, ?string $time, ?string $startDate, ?string $endDate, ReportInfo $info): ProductSalesSheet
    {
        $productFilters = $this->report->productFilters($filters);

        return new ProductSalesSheet(
            $info,
            $this->report,
            $this->report->productSales(
                $this->productTransactionsQuery($time, $startDate, $endDate, $productFilters),
                $productFilters,
                $productFilters['sort'],
            ),
        );
    }

    /**
     * @param  Builder<Transaction>  $transactions
     * @return list<ReportSheet>
     */
    private function transactionSheets(Builder $transactions, ?string $searchQuery, ReportInfo $info): array
    {
        $transactions = $this->applySearch($transactions, $searchQuery);

        return [
            new TransactionsSheet($info, $transactions, $this->report->summary($transactions)),
            new TransactionItemsSheet($info, $transactions),
        ];
    }

    /**
     * The transactions of the period, of one customer type when the sales per
     * product are filtered on it.
     *
     * @param  array{customer_type: int|null}  $filters
     * @return Builder<Transaction>
     */
    private function productTransactionsQuery(?string $time, ?string $startDate, ?string $endDate, array $filters): Builder
    {
        return $this->filteredTransactionsQuery($time, $startDate, $endDate)
            ->when($filters['customer_type'], fn (Builder $query, int $type) => $query->where('customer_type_id', $type));
    }
}
