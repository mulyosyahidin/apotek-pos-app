<?php

namespace App\Services;

use App\Models\CustomerType;
use App\Models\PaymentMethod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The sales figures of the admin report (overview, daily recap, sales per
 * product) and its Excel export. Every method takes the transactions to
 * report on as a query, already filtered by period (and search), and leaves
 * that query unchanged.
 *
 * Sales ("omzet") are the receipt totals (transactions.total_price); sales
 * per product are the sale lines (price x quantity).
 */
class SalesReport
{
    /** Product types the sales per product can be filtered on. */
    public const PRODUCT_TYPES = [
        'obat' => 'Obat',
        'bhp' => 'BHP',
        'none' => 'Tanpa jenis',
        'all' => 'Semua jenis',
    ];

    /**
     * The ways sales are broken down: the id and the name copied at the sale
     * (transactions columns) and the master data model of each.
     */
    private const GROUPS = [
        'types' => ['id' => 'customer_type_id', 'name' => 'customer_type_name', 'model' => CustomerType::class],
        'methods' => ['id' => 'payment_method_id', 'name' => 'payment_method_name', 'model' => PaymentMethod::class],
    ];

    /** Name of the group of sales saved without a payment method. */
    private const MISSING_NAME = 'Tidak tercatat';

    /** How the sales per product can be ordered. */
    public const PRODUCT_SORTS = [
        'sales' => 'Omzet terbesar',
        'quantity' => 'Terjual terbanyak',
        'name' => 'Nama produk',
    ];

    /**
     * The filters of the sales per product from a query string (page or
     * export), invalid values dropped.
     *
     * @param  array<string, mixed>  $query
     * @return array{type: string, group: int|null, customer_type: int|null, search: string|null, sort: string}
     */
    public function productFilters(array $query): array
    {
        $id = fn (string $key) => filter_var($query[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
        $text = fn (string $key) => is_scalar($query[$key] ?? null) ? trim((string) $query[$key]) : '';
        $search = $text('search');

        return [
            'type' => array_key_exists($text('type'), self::PRODUCT_TYPES) ? $text('type') : 'obat',
            'group' => $id('group'),
            'customer_type' => $id('customer_type'),
            'search' => $search !== '' ? $search : null,
            'sort' => array_key_exists($text('sort'), self::PRODUCT_SORTS) ? $text('sort') : 'sales',
        ];
    }

    /**
     * @param  Builder<\App\Models\Transaction>  $transactions
     * @return array{sales: float, transactions: int, units: int, average: float}
     */
    public function summary(Builder $transactions): array
    {
        $row = (clone $transactions)->toBase()
            ->selectRaw('COUNT(*) as transactions, COALESCE(SUM(total_price), 0) as sales, COALESCE(SUM(total_items), 0) as units')
            ->first();

        $count = (int) ($row->transactions ?? 0);
        $sales = (float) ($row->sales ?? 0);

        return [
            'sales' => $sales,
            'transactions' => $count,
            'units' => (int) ($row->units ?? 0),
            'average' => $count > 0 ? $sales / $count : 0.0,
        ];
    }

    /**
     * Sales per customer type, in the order admins set for the types.
     *
     * @param  Builder<\App\Models\Transaction>  $transactions
     * @return list<array{id: int, name: string, sales: float, transactions: int}>
     */
    public function salesByCustomerType(Builder $transactions): array
    {
        return $this->salesBy($transactions, 'types');
    }

    /**
     * Sales per payment method, in the order admins set for the methods:
     * what should be in the cash drawer, on the QRIS account, and so on.
     *
     * @param  Builder<\App\Models\Transaction>  $transactions
     * @return list<array{id: int, name: string, sales: float, transactions: int}>
     */
    public function salesByPaymentMethod(Builder $transactions): array
    {
        return $this->salesBy($transactions, 'methods');
    }

    /**
     * @param  Builder<\App\Models\Transaction>  $transactions
     * @param  key-of<self::GROUPS>  $group
     * @return list<array{id: int, name: string, sales: float, transactions: int}>
     */
    private function salesBy(Builder $transactions, string $group): array
    {
        $rows = (clone $transactions)->toBase()
            ->selectRaw($this->groupColumns($group).', COUNT(*) as transactions, SUM(total_price) as sales')
            ->groupByRaw($this->groupId($group))
            ->get();

        return $this->groups($rows, $group)
            ->map(function (array $item) use ($rows) {
                $row = $rows->firstWhere('group_id', $item['id']);

                return $item + [
                    'sales' => (float) $row->sales,
                    'transactions' => (int) $row->transactions,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * One row per day of the period, newest first, days without sales
     * included. "All time" (no range) starts at the first sale. Days after
     * today are left out.
     *
     * @param  Builder<\App\Models\Transaction>  $transactions
     * @param  array{0: Carbon, 1: Carbon}|null  $range
     * @return array{
     *     types: list<array{id: int, name: string}>,
     *     methods: list<array{id: int, name: string}>,
     *     rows: list<array{date: string, transactions: int, units: int, sales: float, average: float, types: array<int, float>, methods: array<int, float>}>,
     *     totals: array{transactions: int, units: int, sales: float, average: float, types: array<int, float>, methods: array<int, float>}
     * }
     */
    public function dailyRecap(Builder $transactions, ?array $range): array
    {
        // Transaction dates are stored in the application's local time.
        $days = (clone $transactions)->toBase()
            ->selectRaw('SUBSTR(date, 1, 10) as day, COUNT(*) as transactions, SUM(total_items) as units, SUM(total_price) as sales')
            ->groupBy('day')
            ->get()
            ->keyBy('day');

        // Sales per day of each customer type and each payment method.
        $groups = [];
        $groupSales = [];

        foreach (array_keys(self::GROUPS) as $group) {
            $byGroup = (clone $transactions)->toBase()
                ->selectRaw('SUBSTR(date, 1, 10) as day, '.$this->groupColumns($group).', SUM(total_price) as sales')
                ->groupByRaw('SUBSTR(date, 1, 10), '.$this->groupId($group))
                ->get();

            $groups[$group] = $this->groups($byGroup, $group)->values();
            $groupSales[$group] = $byGroup->groupBy('day');
        }

        $today = Carbon::today();
        $start = $range ? $range[0]->copy()->startOfDay() : ($days->isNotEmpty() ? Carbon::parse($days->keys()->min()) : null);
        $end = $range ? $range[1]->copy()->startOfDay() : $today->copy();

        if ($end->gt($today)) {
            $end = $today->copy();
        }

        // A sale dated after today (clock or data error) still shows.
        if ($days->isNotEmpty() && Carbon::parse($days->keys()->max())->gt($end)) {
            $end = Carbon::parse($days->keys()->max());
        }

        $rows = [];
        $totals = ['transactions' => 0, 'units' => 0, 'sales' => 0.0, 'average' => 0.0, 'types' => [], 'methods' => []];

        for ($day = $end->copy(); $start && $day->gte($start); $day->subDay()) {
            $date = $day->toDateString();
            $row = $days->get($date);
            $count = (int) ($row->transactions ?? 0);
            $sales = (float) ($row->sales ?? 0);
            $perGroup = [];

            foreach ($groups as $group => $items) {
                $perGroup[$group] = [];

                foreach ($items as $item) {
                    $value = (float) ($groupSales[$group]->get($date)?->firstWhere('group_id', $item['id'])->sales ?? 0);
                    $perGroup[$group][$item['id']] = $value;
                    $totals[$group][$item['id']] = ($totals[$group][$item['id']] ?? 0.0) + $value;
                }
            }

            $rows[] = [
                'date' => $date,
                'transactions' => $count,
                'units' => (int) ($row->units ?? 0),
                'sales' => $sales,
                'average' => $count > 0 ? $sales / $count : 0.0,
                'types' => $perGroup['types'],
                'methods' => $perGroup['methods'],
            ];

            $totals['transactions'] += $count;
            $totals['units'] += (int) ($row->units ?? 0);
            $totals['sales'] += $sales;
        }

        $totals['average'] = $totals['transactions'] > 0 ? $totals['sales'] / $totals['transactions'] : 0.0;

        return [
            'types' => $groups['types']->all(),
            'methods' => $groups['methods']->all(),
            'rows' => $rows,
            'totals' => $totals,
        ];
    }

    /**
     * Sales per product and unit (a product sold in two units over time gives
     * two rows, so units are never added up across units).
     *
     * @param  Builder<\App\Models\Transaction>  $transactions
     * @param  array{type?: string|null, group?: int|null, search?: string|null}  $filters
     * @param  bool  $countTransactions  Also count the transactions per row (slower over long periods).
     */
    public function productSales(Builder $transactions, array $filters = [], string $sort = 'sales', bool $countTransactions = true): QueryBuilder
    {
        $type = $filters['type'] ?? 'all';

        // Add up the sale lines first, then look up the products of the (few) rows.
        $sales = DB::table('transaction_items')
            ->whereIn('transaction_items.transaction_id', (clone $transactions)->select('transactions.id')->toBase())
            ->select(['transaction_items.product_id', 'transaction_items.unit'])
            ->selectRaw('SUM(transaction_items.quantity) as quantity, SUM(transaction_items.price * transaction_items.quantity) as sales')
            ->when($countTransactions, fn (QueryBuilder $query) => $query->selectRaw('COUNT(DISTINCT transaction_items.transaction_id) as transactions'))
            ->groupBy('transaction_items.product_id', 'transaction_items.unit');

        // Soft-deleted products and groups stay: their sales are history.
        $query = DB::query()
            ->fromSub($sales, 'product_sales')
            ->leftJoin('products', 'products.id', '=', 'product_sales.product_id')
            ->leftJoin('product_groups', 'product_groups.id', '=', 'products.product_group_id')
            ->leftJoin('units', 'units.id', '=', 'products.unit_id')
            ->when(in_array($type, ['obat', 'bhp'], true), fn (QueryBuilder $query) => $query->where('products.type', $type))
            ->when($type === 'none', fn (QueryBuilder $query) => $query->whereNull('products.type'))
            ->when($filters['group'] ?? null, fn (QueryBuilder $query, int $group) => $query->where('products.product_group_id', $group))
            ->when($filters['search'] ?? null, fn (QueryBuilder $query, string $search) => $query->where('products.name', 'like', '%'.$search.'%'))
            ->select([
                'product_sales.*',
                'products.name',
                'products.type',
                'products.stock',
                'units.name as stock_unit',
                'products.deleted_at',
                'product_groups.name as group_name',
            ]);

        match ($sort) {
            'quantity' => $query->orderByDesc('product_sales.quantity')->orderByDesc('product_sales.sales'),
            'name' => $query->orderBy('products.name'),
            default => $query->orderByDesc('product_sales.sales')->orderByDesc('product_sales.quantity'),
        };

        return $query->orderBy('product_sales.product_id')->orderBy('product_sales.unit');
    }

    /**
     * Number of rows and sales of a productSales() query.
     *
     * @return array{rows: int, sales: float}
     */
    public function productSalesTotals(QueryBuilder $productSales): array
    {
        $row = DB::query()
            ->fromSub((clone $productSales)->reorder(), 'product_sales')
            ->selectRaw('COUNT(*) as product_rows, COALESCE(SUM(sales), 0) as sales')
            ->first();

        return [
            'rows' => (int) ($row->product_rows ?? 0),
            'sales' => (float) ($row->sales ?? 0),
        ];
    }

    /**
     * One row of productSales() as sent to the page and the export.
     *
     * @return array{id: int|null, name: string, unit: string, group: string|null, type: string|null, deleted: bool, quantity: int, transactions: int, sales: float, average: float, stock: int|null, stock_unit: string|null}
     */
    public function productRow(object $row): array
    {
        $quantity = (int) $row->quantity;

        return [
            'id' => $row->product_id,
            'name' => $row->name ?? 'Produk tanpa nama',
            'unit' => $row->unit,
            'group' => $row->group_name,
            'type' => $row->type,
            'deleted' => $row->deleted_at !== null,
            'quantity' => $quantity,
            'transactions' => (int) ($row->transactions ?? 0),
            'sales' => (float) $row->sales,
            'average' => $quantity > 0 ? (float) $row->sales / $quantity : 0.0,
            'stock' => $row->stock !== null ? (int) $row->stock : null,
            'stock_unit' => $row->stock_unit,
        ];
    }

    /**
     * The id of a group, 0 for sales saved without one.
     *
     * @param  key-of<self::GROUPS>  $group
     */
    private function groupId(string $group): string
    {
        return 'COALESCE('.self::GROUPS[$group]['id'].', 0)';
    }

    /**
     * The select columns group_id and group_name (the name copied at the sale).
     *
     * @param  key-of<self::GROUPS>  $group
     */
    private function groupColumns(string $group): string
    {
        return $this->groupId($group).' as group_id, MAX('.self::GROUPS[$group]['name'].') as group_name';
    }

    /**
     * The customer types or payment methods found in grouped rows, named by
     * their current name, in the order admins set; one that no longer exists
     * keeps its old name, and sales without one come last.
     *
     * @param  Collection<int, \stdClass>  $rows
     * @param  key-of<self::GROUPS>  $group
     * @return Collection<int, array{id: int, name: string}>
     */
    private function groups(Collection $rows, string $group): Collection
    {
        $rows = $rows->each(fn (\stdClass $row) => $row->group_id = (int) $row->group_id);
        $ids = $rows->pluck('group_id')->unique();
        $model = self::GROUPS[$group]['model'];
        $current = $model::query()->whereIn('id', $ids)->ordered()->get(['id', 'name']);
        $missing = $ids->diff($current->pluck('id'))->sortBy(fn (int $id) => $id === 0 ? PHP_INT_MAX : $id);

        return $current
            ->map(fn (CustomerType|PaymentMethod $item) => ['id' => (int) $item->id, 'name' => (string) $item->name])
            ->concat($missing->map(fn (int $id) => [
                'id' => $id,
                'name' => $id === 0 ? self::MISSING_NAME : (string) $rows->firstWhere('group_id', $id)->group_name,
            ]))
            ->values();
    }
}
