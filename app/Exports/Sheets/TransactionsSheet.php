<?php

namespace App\Exports\Sheets;

use App\Exports\ReportInfo;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithMapping;

/**
 * "Transaksi": one row per sale, oldest first.
 */
class TransactionsSheet extends ReportSheet implements FromQuery, WithMapping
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

    protected function columns(): array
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

    /**
     * @return Builder<Transaction>
     */
    public function query(): Builder
    {
        return (clone $this->transactions)
            ->with('cashier:id,name')
            ->orderBy('date')
            ->orderBy('id');
    }

    /**
     * @param  Transaction  $transaction
     */
    public function map($transaction): array
    {
        return [
            $transaction->invoice_number,
            self::excelDate($transaction->date),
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

    protected function totals(): array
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
