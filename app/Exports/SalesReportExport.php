<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * The sales report workbook: the sheets of the report tab being exported.
 */
class SalesReportExport implements WithMultipleSheets
{
    /**
     * @param  list<object>  $sheets
     */
    public function __construct(private readonly array $sheets) {}

    /**
     * @return list<object>
     */
    public function sheets(): array
    {
        return $this->sheets;
    }
}
