<?php

namespace App\Exports\Sheets;

use App\Exports\ReportInfo;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * A sheet of the sales report export: a title, the report details (period,
 * filters, ...), a blank row, the column headings, the rows and an optional
 * total row. Text is always written as text, so a value such as a customer
 * name starting with "=" never becomes an Excel formula.
 */
abstract class ReportSheet extends DefaultValueBinder implements WithCustomValueBinder, WithEvents, WithHeadings, WithStrictNullComparison, WithTitle
{
    private const FORMATS = [
        'number' => '#,##0',
        'money' => '#,##0',
        'date' => 'dd/mm/yyyy',
        'datetime' => 'dd/mm/yyyy hh:mm',
        'percent' => '0.0%',
    ];

    public function __construct(protected readonly ReportInfo $info) {}

    /**
     * The columns: heading, width and an optional number format (a key of FORMATS).
     *
     * @return list<array{0: string, 1: int, 2?: string}>
     */
    abstract protected function columns(): array;

    /**
     * The total row, or null for none.
     *
     * @return list<mixed>|null
     */
    protected function totals(): ?array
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

    public function bindValue(Cell $cell, $value)
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $columns = $this->columns();
                $lastColumn = Coordinate::stringFromColumnIndex(count($columns));
                $headingRow = count($this->headings());
                $lastRow = $sheet->getHighestRow();

                if (($totals = $this->totals()) !== null) {
                    $lastRow = max($lastRow, $headingRow) + 1;
                    $sheet->fromArray($totals, null, 'A'.$lastRow, true);
                    $sheet->getStyle('A'.$lastRow.':'.$lastColumn.$lastRow)->applyFromArray([
                        'font' => ['bold' => true],
                        'borders' => ['top' => ['borderStyle' => Border::BORDER_THIN]],
                    ]);
                }

                foreach ($columns as $index => $column) {
                    $letter = Coordinate::stringFromColumnIndex($index + 1);
                    $sheet->getColumnDimension($letter)->setWidth($column[1]);

                    if (isset($column[2]) && $lastRow > $headingRow) {
                        $sheet->getStyle($letter.($headingRow + 1).':'.$letter.$lastRow)
                            ->getNumberFormat()
                            ->setFormatCode(self::FORMATS[$column[2]]);
                    }
                }

                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);

                if ($headingRow > 3) {
                    $sheet->getStyle('A2:A'.($headingRow - 2))->getFont()->setBold(true);
                }

                $sheet->getStyle('A'.$headingRow.':'.$lastColumn.$headingRow)->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E4E4E7']],
                    'borders' => ['bottom' => ['borderStyle' => Border::BORDER_THIN]],
                ]);
                $sheet->freezePane('A'.($headingRow + 1));
            },
        ];
    }

    /**
     * A date as an Excel date value (formatted by the column's format).
     */
    protected static function excelDate(string|DateTimeInterface $date): float
    {
        return (float) Date::dateTimeToExcel(Carbon::parse($date));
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
