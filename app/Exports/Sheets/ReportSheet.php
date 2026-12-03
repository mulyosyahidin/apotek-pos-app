<?php

namespace App\Exports\Sheets;

use App\Exports\ReportInfo;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * A sheet of the sales report export (written by SalesReportExport): a
 * title, the report details (period, filters, ...), a blank row, the column
 * headings, the rows and an optional total row.
 */
abstract class ReportSheet
{
    public function __construct(protected readonly ReportInfo $info) {}

    abstract public function title(): string;

    /**
     * The columns: heading, width and an optional number format (number,
     * money, date, datetime or percent).
     *
     * @return list<array{0: string, 1: int, 2?: string}>
     */
    abstract public function columns(): array;

    /**
     * The rows, one list of values per row. A generator keeps only the rows
     * being written in memory.
     *
     * @return iterable<list<mixed>>
     */
    abstract public function rows(): iterable;

    /**
     * The total row, or null for none. Read after the rows.
     *
     * @return list<mixed>|null
     */
    public function totals(): ?array
    {
        return null;
    }

    /**
     * @return list<list<string>>
     */
    public function headings(): array
    {
        return [
            ['Laporan Penjualan · '.$this->title()],
            ...array_map(fn (array $detail) => [$detail[0], $detail[1]], $this->info->details),
            [''],
            array_map(fn (array $column) => $column[0], $this->columns()),
        ];
    }

    /**
     * A date or date and time, shown with the column's format.
     */
    protected static function date(string|DateTimeInterface $date): Carbon
    {
        return Carbon::parse($date);
    }

    protected static function productType(?string $type): string
    {
        return match ($type) {
            'obat' => 'Obat',
            'bhp' => 'BHP',
            default => '-',
        };
    }

    /**
     * The change from a previous value as a fraction (0.25 = 25% up), or
     * null when there is nothing to compare with.
     */
    protected static function change(float $current, ?float $previous): ?float
    {
        return $previous !== null && $previous > 0 ? ($current - $previous) / $previous : null;
    }
}
