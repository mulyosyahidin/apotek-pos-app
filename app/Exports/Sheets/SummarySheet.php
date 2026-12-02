<?php

namespace App\Exports\Sheets;

use App\Exports\ReportInfo;
use Maatwebsite\Excel\Concerns\FromArray;

/**
 * "Ringkasan": the overview figures of the period next to those of the
 * period it is compared with, and the sales per customer type.
 */
class SummarySheet extends ReportSheet implements FromArray
{
    /**
     * @param  array{sales: float, transactions: int, units: int, average: float}  $summary
     * @param  array{sales: float, transactions: int, units: int, average: float}|null  $previous
     * @param  list<array{id: int, name: string, sales: float, transactions: int}>  $types
     * @param  list<array{id: int, name: string, sales: float, transactions: int}>  $previousTypes
     */
    public function __construct(
        ReportInfo $info,
        private readonly array $summary,
        private readonly ?array $previous,
        private readonly array $types,
        private readonly array $previousTypes,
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

        // Types sold in this period first, then those only sold in the other one.
        $previousSales = collect($this->previousTypes)->keyBy('id');
        $types = collect($this->types)->concat(
            collect($this->previousTypes)->whereNotIn('id', collect($this->types)->pluck('id'))->map(fn (array $type) => ['sales' => 0.0] + $type),
        );

        foreach ($types as $type) {
            $rows[] = $this->row(
                'Omzet '.$type['name'],
                (float) $type['sales'],
                $this->previous ? (float) ($previousSales->get($type['id'])['sales'] ?? 0) : null,
            );
        }

        return $rows;
    }

    /**
     * @return list<string|float|null>
     */
    private function row(string $label, float $current, ?float $previous): array
    {
        return [$label, $current, $previous, self::change($current, $previous)];
    }
}
