<?php

namespace App\Exports\Sheets;

use App\Exports\ReportInfo;
use Maatwebsite\Excel\Concerns\FromArray;

/**
 * A sheet that only explains why its data is left out.
 */
class NoticeSheet extends ReportSheet implements FromArray
{
    public function __construct(
        private readonly string $sheetTitle,
        ReportInfo $info,
        private readonly string $message,
    ) {
        parent::__construct($info);
    }

    public function title(): string
    {
        return $this->sheetTitle;
    }

    protected function columns(): array
    {
        return [['Keterangan', 100]];
    }

    public function array(): array
    {
        return [[$this->message]];
    }
}
