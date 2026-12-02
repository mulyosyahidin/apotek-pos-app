<?php

namespace App\Exports\Sheets;

use App\Exports\ReportInfo;
use App\Services\SalesReport;
use Illuminate\Database\Query\Builder;
use Maatwebsite\Excel\Concerns\FromArray;

/**
 * "Penjualan Produk": sales per product and unit (SalesReport::productSales()).
 */
class ProductSalesSheet extends ReportSheet implements FromArray
{
    public function __construct(
        ReportInfo $info,
        private readonly SalesReport $report,
        private readonly Builder $productSales,
    ) {
        parent::__construct($info);
    }

    public function title(): string
    {
        return 'Penjualan Produk';
    }

    protected function columns(): array
    {
        return [
            ['No', 6],
            ['Produk', 36],
            ['Grup', 22],
            ['Jenis', 10],
            ['Satuan', 10],
            ['Terjual', 10, 'number'],
            ['Transaksi', 11, 'number'],
            ['Omzet', 16, 'money'],
            ['Harga Rata-rata', 15, 'money'],
            ['Sisa Stok', 10, 'number'],
            ['Satuan Stok', 11],
            ['Keterangan', 16],
        ];
    }

    public function array(): array
    {
        return (clone $this->productSales)->get()->values()->map(function (object $row, int $index) {
            $product = $this->report->productRow($row);

            return [
                $index + 1,
                $product['name'],
                $product['group'],
                self::productType($product['type']),
                $product['unit'],
                $product['quantity'],
                $product['transactions'],
                $product['sales'],
                $product['average'],
                $product['stock'],
                $product['stock_unit'],
                $product['deleted'] ? 'Produk dihapus' : null,
            ];
        })->all();
    }

    protected function totals(): array
    {
        $totals = $this->report->productSalesTotals($this->productSales);

        return [null, 'Total ('.$totals['rows'].' baris)', null, null, null, null, null, $totals['sales']];
    }
}
