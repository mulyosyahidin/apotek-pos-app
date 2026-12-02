<?php

namespace App\Exports\Sheets;

use App\Exports\ReportInfo;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithMapping;

/**
 * "Rincian Item": one row per sale line, oldest first.
 */
class TransactionItemsSheet extends ReportSheet implements FromQuery, WithMapping
{
    /**
     * Above this many lines the sheet only says to export a shorter period:
     * the whole workbook is built in memory (about a year of sales fits).
     */
    public const MAX_ROWS = 40000;

    public function __construct(
        ReportInfo $info,
        private readonly QueryBuilder $items,
        private readonly int $count,
    ) {
        parent::__construct($info);
    }

    /**
     * The sheet for the lines of these transactions, or a note when there
     * are more than MAX_ROWS of them.
     *
     * @param  Builder<Transaction>  $transactions
     */
    public static function forTransactions(ReportInfo $info, Builder $transactions): ReportSheet
    {
        $items = self::itemsQuery($transactions);
        $count = (clone $items)->count();

        if ($count > self::MAX_ROWS) {
            return new NoticeSheet('Rincian Item', $info, 'Rincian item tidak disertakan: periode ini memiliki '
                .number_format($count, 0, ',', '.').' baris, melebihi batas '
                .number_format(self::MAX_ROWS, 0, ',', '.').' baris. Unduh ulang dengan periode yang lebih pendek.');
        }

        return new self($info, $items, $count);
    }

    /**
     * @param  Builder<Transaction>  $transactions
     */
    private static function itemsQuery(Builder $transactions): QueryBuilder
    {
        // Soft-deleted products and groups keep their names in the history.
        return DB::table('transaction_items')
            ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id')
            ->leftJoin('products', 'products.id', '=', 'transaction_items.product_id')
            ->leftJoin('product_groups', 'product_groups.id', '=', 'products.product_group_id')
            ->leftJoin('users', 'users.id', '=', 'transactions.user_id')
            ->whereIn('transaction_items.transaction_id', (clone $transactions)->select('transactions.id')->toBase())
            ->select([
                'transaction_items.id',
                'transaction_items.transaction_id',
                'transactions.date',
                'products.name as product_name',
                'products.type as product_type',
                'product_groups.name as group_name',
                'transaction_items.unit',
                'transaction_items.quantity',
                'transaction_items.price',
                'transactions.customer_type_name',
                'users.name as cashier_name',
            ])
            ->orderBy('transactions.date')
            ->orderBy('transaction_items.transaction_id')
            ->orderBy('transaction_items.id');
    }

    public function title(): string
    {
        return 'Rincian Item';
    }

    protected function columns(): array
    {
        return [
            ['No. Nota', 22],
            ['Tanggal', 17, 'datetime'],
            ['Produk', 36],
            ['Jenis', 10],
            ['Grup', 22],
            ['Satuan', 10],
            ['Jumlah', 9, 'number'],
            ['Harga', 14, 'money'],
            ['Subtotal', 15, 'money'],
            ['Tipe Pembeli', 14],
            ['Kasir', 18],
        ];
    }

    public function query(): QueryBuilder
    {
        return $this->items;
    }

    /**
     * @param  object  $item
     */
    public function map($item): array
    {
        return [
            Transaction::invoiceNumberFor((int) $item->transaction_id, $item->date),
            self::excelDate($item->date),
            $item->product_name ?? 'Produk tanpa nama',
            self::productType($item->product_type),
            $item->group_name,
            $item->unit,
            (int) $item->quantity,
            (float) $item->price,
            (float) $item->price * (int) $item->quantity,
            $item->customer_type_name,
            $item->cashier_name,
        ];
    }

    protected function totals(): array
    {
        $subtotal = (clone $this->items)->reorder()->sum(DB::raw('transaction_items.price * transaction_items.quantity'));

        return ['Total', null, $this->count.' baris', null, null, null, null, null, (float) $subtotal];
    }
}
