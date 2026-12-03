<?php

namespace App\Exports\Sheets;

use App\Exports\ReportInfo;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\FromArray;

/**
 * "Rekap Harian": one row per day of the period, oldest first, with the
 * sales per customer type and per payment method, and the totals of the
 * period.
 */
class DailyRecapSheet extends ReportSheet implements FromArray
{
    /**
     * @param  array{
     *     types: list<array{id: int, name: string}>,
     *     methods: list<array{id: int, name: string}>,
     *     rows: list<array{date: string, transactions: int, units: int, sales: float, average: float, types: array<int, float>, methods: array<int, float>}>,
     *     totals: array{transactions: int, units: int, sales: float, average: float, types: array<int, float>, methods: array<int, float>}
     * }  $recap  See SalesReport::dailyRecap().
     */
    public function __construct(ReportInfo $info, private readonly array $recap)
    {
        parent::__construct($info);
    }

    public function title(): string
    {
        return 'Rekap Harian';
    }

    protected function columns(): array
    {
        return [
            ['Tanggal', 12, 'date'],
            ['Hari', 10],
            ['Transaksi', 11, 'number'],
            ['Unit', 10, 'number'],
            ['Omzet', 16, 'money'],
            ['Rata-rata', 14, 'money'],
            ...array_map(fn (array $type) => ['Omzet '.$type['name'], 16, 'money'], $this->recap['types']),
            ...array_map(fn (array $method) => ['Bayar '.$method['name'], 16, 'money'], $this->recap['methods']),
        ];
    }

    public function array(): array
    {
        return array_map(function (array $row) {
            $date = Carbon::parse($row['date']);

            return [
                self::excelDate($date),
                $date->locale('id')->isoFormat('dddd'),
                $row['transactions'],
                $row['units'],
                $row['sales'],
                $row['average'],
                ...$this->perGroup('types', $row['types']),
                ...$this->perGroup('methods', $row['methods']),
            ];
        }, array_reverse($this->recap['rows']));
    }

    protected function totals(): array
    {
        $totals = $this->recap['totals'];

        return [
            'Total',
            count($this->recap['rows']).' hari',
            $totals['transactions'],
            $totals['units'],
            $totals['sales'],
            $totals['average'],
            ...$this->perGroup('types', $totals['types']),
            ...$this->perGroup('methods', $totals['methods']),
        ];
    }

    /**
     * @param  'types'|'methods'  $group
     * @param  array<int, float>  $sales
     * @return list<float>
     */
    private function perGroup(string $group, array $sales): array
    {
        return array_map(fn (array $item) => (float) ($sales[$item['id']] ?? 0), $this->recap[$group]);
    }
}
