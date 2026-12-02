<?php

namespace App\Services;

use App\Models\CustomerType;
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

    /** How the sales per product can be ordered. */
    public const PRODUCT_SORTS = [
        'sales' => 'Omzet terbesar',
        'quantity' => 'Terjual terbanyak',
        'name' => 'Nama produk',
    ];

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
        $rows = (clone $transactions)->toBase()
            ->selectRaw('customer_type_id, MAX(customer_type_name) as type_name, COUNT(*) as transactions, SUM(total_price) as sales')
            ->groupBy('customer_type_id')
            ->get();

        return $this->customerTypes($rows)
            ->map(function (array $type) use ($rows) {
                $row = $rows->firstWhere('customer_type_id', $type['id']);

                return $type + [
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
     *     rows: list<array{date: string, transactions: int, units: int, sales: float, average: float, types: array<int, float>}>,
     *     totals: array{transactions: int, units: int, sales: float, average: float, types: array<int, float>}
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

        $byType = (clone $transactions)->toBase()
            ->selectRaw('SUBSTR(date, 1, 10) as day, customer_type_id, MAX(customer_type_name) as type_name, SUM(total_price) as sales')
            ->groupBy('day', 'customer_type_id')
            ->get();

        $types = $this->customerTypes($byType)->values();
        $typeSales = $byType->groupBy('day');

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
        $totals = ['transactions' => 0, 'units' => 0, 'sales' => 0.0, 'average' => 0.0, 'types' => []];

        for ($day = $end->copy(); $start && $day->gte($start); $day->subDay()) {
            $date = $day->toDateString();
            $row = $days->get($date);
            $count = (int) ($row->transactions ?? 0);
            $sales = (float) ($row->sales ?? 0);
            $perType = [];

            foreach ($types as $type) {
                $perType[$type['id']] = (float) ($typeSales->get($date)?->firstWhere('customer_type_id', $type['id'])->sales ?? 0);
                $totals['types'][$type['id']] = ($totals['types'][$type['id']] ?? 0.0) + $perType[$type['id']];
            }

            $rows[] = [
                'date' => $date,
                'transactions' => $count,
                'units' => (int) ($row->units ?? 0),
                'sales' => $sales,
                'average' => $count > 0 ? $sales / $count : 0.0,
                'types' => $perType,
            ];

            $totals['transactions'] += $count;
            $totals['units'] += (int) ($row->units ?? 0);
            $totals['sales'] += $sales;
        }

        $totals['average'] = $totals['transactions'] > 0 ? $totals['sales'] / $totals['transactions'] : 0.0;

        return [
            'types' => $types->map(fn (array $type) => ['id' => $type['id'], 'name' => $type['name']])->all(),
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
            ->when(in_array($type, ['obat', 'bhp'], true), fn (QueryBuilder $query) => $query->where('products.type', $type))
            ->when($type === 'none', fn (QueryBuilder $query) => $query->whereNull('products.type'))
            ->when($filters['group'] ?? null, fn (QueryBuilder $query, int $group) => $query->where('products.product_group_id', $group))
            ->when($filters['search'] ?? null, fn (QueryBuilder $query, string $search) => $query->where('products.name', 'like', '%'.$search.'%'))
            ->select([
                'product_sales.*',
                'products.name',
                'products.type',
                'products.stock',
                'products.unit as stock_unit',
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
     * The customer types found in grouped rows (customer_type_id and the
     * type_name copied at the sale), named by their current name, in the
     * order admins set; a type that no longer exists keeps its old name.
     *
     * @param  Collection<int, \stdClass>  $rows
     * @return Collection<int, array{id: int, name: string}>
     */
    private function customerTypes(Collection $rows): Collection
    {
        $ids = $rows->pluck('customer_type_id')->unique()->map(fn ($id) => (int) $id);
        $current = CustomerType::whereIn('id', $ids)->ordered()->get(['id', 'name']);
        $missing = $ids->diff($current->pluck('id'))->sort();

        return $current
            ->map(fn (CustomerType $type) => ['id' => $type->id, 'name' => $type->name])
            ->concat($missing->map(fn (int $id) => [
                'id' => $id,
                'name' => (string) $rows->firstWhere('customer_type_id', $id)->type_name,
            ]))
            ->values();
    }
}
