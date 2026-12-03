<?php

namespace App\Exports\Sheets;

use App\Exports\ReportInfo;
use Maatwebsite\Excel\Concerns\FromArray;

/**
 * "Ringkasan": the overview figures of the period next to those of the
 * period it is compared with, and the sales per customer type and per
 * payment method.
 */
class SummarySheet extends ReportSheet implements FromArray
{
    /**
     * @param  array{sales: float, transactions: int, units: int, average: float}  $summary
     * @param  array{sales: float, transactions: int, units: int, average: float}|null  $previous
     * @param  list<array{id: int, name: string, sales: float, transactions: int}>  $types
     * @param  list<array{id: int, name: string, sales: float, transactions: int}>  $previousTypes
     * @param  list<array{id: int, name: string, sales: float, transactions: int}>  $methods
     * @param  list<array{id: int, name: string, sales: float, transactions: int}>  $previousMethods
     */
    public function __construct(
        ReportInfo $info,
        private readonly array $summary,
        private readonly ?array $previous,
        private readonly array $types,
        private readonly array $previousTypes,
        private readonly array $methods = [],
        private readonly array $previousMethods = [],
    ) {
        parent::__construct($info);
    }

    public function title(): string
    {
        return 'Ringkasan';
    }

    protected function columns(): array
    {
        return [
            ['Keterangan', 34],
            ['Periode Ini', 18, 'number'],
            ['Pembanding', 18, 'number'],
            ['Perubahan', 12, 'percent'],
        ];
    }

    public function array(): array
    {
        $rows = [];

        foreach ([
            'sales' => 'Omzet',
            'transactions' => 'Jumlah Transaksi',
            'average' => 'Rata-rata per Transaksi',
            'units' => 'Unit Terjual',
        ] as $key => $label) {
            $rows[] = $this->row($label, (float) $this->summary[$key], $this->previous ? (float) $this->previous[$key] : null);
        }

        foreach ([[$this->types, $this->previousTypes], [$this->methods, $this->previousMethods]] as [$current, $previous]) {
            array_push($rows, ...$this->groupRows($current, $previous));
        }

        return $rows;
    }

    /**
     * "Omzet <name>" rows of the customer types or payment methods: those
     * sold in this period first, then those only sold in the other one.
     *
     * @param  list<array{id: int, name: string, sales: float, transactions: int}>  $current
     * @param  list<array{id: int, name: string, sales: float, transactions: int}>  $previous
     * @return list<list<string|float|null>>
     */
    private function groupRows(array $current, array $previous): array
    {
        $previousSales = collect($previous)->keyBy('id');
        $items = collect($current)->concat(
            collect($previous)->whereNotIn('id', collect($current)->pluck('id'))->map(fn (array $item) => ['sales' => 0.0] + $item),
        );

        return $items->map(fn (array $item) => $this->row(
            'Omzet '.$item['name'],
            (float) $item['sales'],
            $this->previous ? (float) ($previousSales->get($item['id'])['sales'] ?? 0) : null,
        ))->values()->all();
    }

    /**
     * @return list<string|float|null>
     */
    private function row(string $label, float $current, ?float $previous): array
    {
        return [$label, $current, $previous, self::change($current, $previous)];
    }
}
