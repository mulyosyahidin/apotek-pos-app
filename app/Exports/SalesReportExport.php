<?php

namespace App\Exports;

use App\Exports\Sheets\ReportSheet;
use DateTimeInterface;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * The sales report workbook: the sheets of the report tab being exported.
 *
 * Written with OpenSpout, which streams each row to the file: memory stays
 * the same however many rows a sheet has (PhpSpreadsheet kept every cell in
 * memory, about 8 KB per row). A sheet with more rows than Excel allows
 * continues on a new sheet ("Transaksi (2)", ...).
 */
class SalesReportExport
{
    /** Rows per worksheet in Excel. */
    public const MAX_SHEET_ROWS = 1_048_576;

    private const FORMATS = [
        'number' => '#,##0',
        'money' => '#,##0',
        'date' => 'dd/mm/yyyy',
        'datetime' => 'dd/mm/yyyy hh:mm',
        'percent' => '0.0%',
    ];

    /** Sheet names are at most 31 characters in Excel. */
    private const MAX_SHEET_NAME = 31;

    /**
     * @param  list<ReportSheet>  $sheets
     */
    public function __construct(private readonly array $sheets) {}

    /**
     * @return list<ReportSheet>
     */
    public function sheets(): array
    {
        return $this->sheets;
    }

    /**
     * Write the workbook to a file (an absolute path).
     */
    public function writeTo(string $path): void
    {
        $writer = new Writer;
        $writer->openToFile($path);

        try {
            foreach ($this->sheets as $index => $sheet) {
                $this->writeSheet($writer, $sheet, $index === 0);
            }
        } finally {
            $writer->close();
        }
    }

    private function writeSheet(Writer $writer, ReportSheet $sheet, bool $isFirst): void
    {
        $columns = $sheet->columns();
        $headings = $sheet->headings();
        // Each part of the sheet repeats the headings and keeps a row for the total.
        $maxDataRows = self::MAX_SHEET_ROWS - count($headings) - 1;

        $columnStyles = array_map(
            fn (array $column) => isset($column[2]) ? (new Style)->setFormat(self::FORMATS[$column[2]]) : null,
            $columns,
        );

        $part = 1;
        $this->startPart($writer, $sheet, $isFirst, $part, $columns, $headings);
        $rowsInPart = 0;

        foreach ($sheet->rows() as $values) {
            if ($rowsInPart === $maxDataRows) {
                $this->startPart($writer, $sheet, false, ++$part, $columns, $headings);
                $rowsInPart = 0;
            }

            $writer->addRow($this->row($values, $columnStyles));
            $rowsInPart++;
        }

        // Read after the rows: a sheet may add up its total while they are written.
        if (($totals = $sheet->totals()) !== null) {
            $topBorder = new Border(new BorderPart(Border::TOP, Color::BLACK, Border::WIDTH_THIN, Border::STYLE_SOLID));
            $totalStyles = array_map(function (array $column) use ($topBorder) {
                $style = (new Style)->setFontBold()->setBorder($topBorder);

                return isset($column[2]) ? $style->setFormat(self::FORMATS[$column[2]]) : $style;
            }, $columns);

            $writer->addRow($this->row($totals, $totalStyles));
        }
    }

    /**
     * A new worksheet for the sheet (or the next part of it), with the
     * column widths, frozen headings, title, report details and headings.
     *
     * @param  list<array{0: string, 1: int, 2?: string}>  $columns
     * @param  list<list<string>>  $headings
     */
    private function startPart(Writer $writer, ReportSheet $sheet, bool $useCurrent, int $part, array $columns, array $headings): void
    {
        $worksheet = $useCurrent ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
        $suffix = $part > 1 ? ' ('.$part.')' : '';
        $worksheet->setName(mb_substr($sheet->title(), 0, self::MAX_SHEET_NAME - mb_strlen($suffix)).$suffix);

        foreach ($columns as $index => $column) {
            $worksheet->setColumnWidth($column[1], $index + 1);
        }

        $worksheet->setSheetView((new SheetView)->setFreezeRow(count($headings) + 1));

        $bold = (new Style)->setFontBold();
        $lastHeading = count($headings) - 1;

        foreach ($headings as $index => $values) {
            $styles = match (true) {
                // The report title.
                $index === 0 => [(new Style)->setFontBold()->setFontSize(13)],
                // The column headings.
                $index === $lastHeading => array_fill(0, count($values), (new Style)
                    ->setFontBold()
                    ->setBackgroundColor('E4E4E7')
                    ->setBorder(new Border(new BorderPart(Border::BOTTOM, Color::BLACK, Border::WIDTH_THIN, Border::STYLE_SOLID)))),
                // The report details: the label in bold.
                default => [$bold],
            };

            $writer->addRow($this->row($values, $styles));
        }
    }

    /**
     * Text is always written as text, so a value such as a customer name
     * starting with "=" never becomes an Excel formula.
     *
     * @param  list<mixed>  $values
     * @param  array<int, Style|null>  $styles
     */
    private function row(array $values, array $styles): Row
    {
        $cells = [];

        foreach ($values as $index => $value) {
            $style = $styles[$index] ?? null;

            $cells[] = match (true) {
                $value === null, $value === '' => new Cell\EmptyCell(null, $style),
                is_string($value) => new Cell\StringCell($value, $style),
                is_int($value), is_float($value) => new Cell\NumericCell($value, $style),
                is_bool($value) => new Cell\BooleanCell($value, $style),
                $value instanceof DateTimeInterface => new Cell\DateTimeCell($value, $style),
                default => new Cell\EmptyCell(null, $style),
            };
        }

        return new Row($cells);
    }
}
