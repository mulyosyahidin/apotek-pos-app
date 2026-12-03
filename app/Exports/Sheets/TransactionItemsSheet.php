<?php

namespace App\Exports\Sheets;

use App\Exports\ReportInfo;
use App\Exports\TransactionChunks;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * "Rincian Item": one row per sale line, oldest first.
 */
class TransactionItemsSheet extends ReportSheet
{
    /** Lines written, added up while the rows are written (for the total). */
    private int $count = 0;

    private float $subtotal = 0.0;

    /**
     * @param  Builder<Transaction>  $transactions
     */
    public function __construct(
        ReportInfo $info,
        private readonly Builder $transactions,
    ) {
        parent::__construct($info);
    }

    public function title(): string
    {
        return 'Rincian Item';
    }

    public function columns(): array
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

    /**
     * The lines of a chunk of sales at a time, in the order of the sales.
     */
    public function rows(): iterable
    {
        $this->count = 0;
        $this->subtotal = 0.0;

        $transactions = (clone $this->transactions)->select([
            'transactions.id',
            'transactions.date',
            'transactions.customer_type_name',
            'transactions.user_id',
        ]);

        foreach (TransactionChunks::of($transactions) as $chunk) {
            $chunk->load('cashier:id,name');

            // Soft-deleted products and groups keep their names in the history.
            $items = DB::table('transaction_items')
                ->leftJoin('products', 'products.id', '=', 'transaction_items.product_id')
                ->leftJoin('product_groups', 'product_groups.id', '=', 'products.product_group_id')
                ->whereIn('transaction_items.transaction_id', $chunk->modelKeys())
                ->orderBy('transaction_items.id')
                ->get([
                    'transaction_items.transaction_id',
                    'products.name as product_name',
                    'products.type as product_type',
                    'product_groups.name as group_name',
                    'transaction_items.unit',
                    'transaction_items.quantity',
                    'transaction_items.price',
                ])
                ->groupBy('transaction_id');

            foreach ($chunk as $transaction) {
                foreach ($items->get($transaction->id, []) as $item) {
                    yield $this->row($transaction, $item);
                }
            }
        }
    }

    /**
     * @return list<mixed>
     */
    private function row(Transaction $transaction, object $item): array
    {
        $subtotal = (float) $item->price * (int) $item->quantity;
        $this->count++;
        $this->subtotal += $subtotal;

        return [
            $transaction->invoice_number,
            self::date($transaction->date),
            $item->product_name ?? 'Produk tanpa nama',
            self::productType($item->product_type),
            $item->group_name,
            $item->unit,
            (int) $item->quantity,
            (float) $item->price,
            $subtotal,
            $transaction->customer_type_name,
            $transaction->cashier?->name,
        ];
    }

    public function totals(): array
    {
        return ['Total', null, $this->count.' baris', null, null, null, null, null, $this->subtotal];
    }
}
