<?php

namespace App\Exports\Sheets;

use App\Exports\ReportInfo;
use App\Exports\TransactionChunks;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Builder;

/**
 * "Transaksi": one row per sale, oldest first.
 */
class TransactionsSheet extends ReportSheet
{
    /**
     * @param  Builder<Transaction>  $transactions
     * @param  array{sales: float, transactions: int, units: int, average: float}  $summary
     */
    public function __construct(
        ReportInfo $info,
        private readonly Builder $transactions,
        private readonly array $summary,
    ) {
        parent::__construct($info);
    }

    public function title(): string
    {
        return 'Transaksi';
    }

    public function columns(): array
    {
        return [
            ['No. Nota', 22],
            ['Tanggal', 17, 'datetime'],
            ['Pelanggan', 24],
            ['Tipe Pembeli', 14],
            ['Jumlah Item', 12, 'number'],
            ['Total', 15, 'money'],
            ['Metode Bayar', 15],
            ['Dibayar', 15, 'money'],
            ['Kembali', 13, 'money'],
            ['Kasir', 18],
            ['Status Bayar', 13],
        ];
    }

    public function rows(): iterable
    {
        foreach (TransactionChunks::of($this->transactions) as $chunk) {
            $chunk->load('cashier:id,name');

            foreach ($chunk as $transaction) {
                yield $this->row($transaction);
            }
        }
    }

    /**
     * @return list<mixed>
     */
    private function row(Transaction $transaction): array
    {
        return [
            $transaction->invoice_number,
            self::date($transaction->date),
            $transaction->customer_name,
            // The type's name at the time of the sale, not its current name.
            $transaction->customer_type_name,
            (int) $transaction->total_items,
            (float) $transaction->total_price,
            // The method's name at the time of the sale.
            $transaction->payment_method_name,
            // Not recorded for sales made before the receipt feature.
            $transaction->paid_amount !== null ? (float) $transaction->paid_amount : null,
            $transaction->change_amount !== null ? (float) $transaction->change_amount : null,
            $transaction->cashier?->name,
            match ($transaction->payment_type) {
                'paid-off' => 'Lunas',
                'debt' => 'Hutang',
                default => 'Tidak Diketahui',
            },
        ];
    }

    public function totals(): array
    {
        return [
            'Total',
            null,
            $this->summary['transactions'].' transaksi',
            null,
            $this->summary['units'],
            $this->summary['sales'],
        ];
    }
}
