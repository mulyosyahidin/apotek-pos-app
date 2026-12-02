<?php

namespace App\Exports;

/**
 * What every sheet of a report export states under its title: the period,
 * the filters used and who made the export when.
 */
final class ReportInfo
{
    /**
     * @param  list<array{0: string, 1: string}>  $details  Label and value pairs.
     */
    public function __construct(public readonly array $details) {}
}
