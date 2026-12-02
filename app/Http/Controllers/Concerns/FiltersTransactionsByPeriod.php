<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Transaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * The period filter ("Hari Ini", "Kemarin", custom range, ...) and customer
 * search shared by the admin sales report and the cashier's own transactions.
 */
trait FiltersTransactionsByPeriod
{
    protected function reportPeriod(Request $request): array
    {
        return [
            'time' => $request->query('time') ?? '1',
            'start_date' => $request->query('start_date'),
            'end_date' => $request->query('end_date'),
        ];
    }

    protected function filteredTransactionsQuery(?string $time, ?string $startDate, ?string $endDate): Builder
    {
        $query = Transaction::query();

        if ($range = $this->dateRange($time, $startDate, $endDate)) {
            $query->whereBetween('date', [$range[0]->startOfDay(), $range[1]->endOfDay()]);
        }

        return $query;
    }

    protected function dateRange(?string $time, ?string $startDate, ?string $endDate): ?array
    {
        $today = Carbon::today();

        return match ($time) {
            '1' => [$today, $today->copy()],
            '2' => [$today->copy()->startOfWeek(), $today->endOfWeek()],
            '3' => [$today->copy()->startOfMonth(), $today->endOfMonth()],
            '4' => [$today->copy()->startOfYear(), $today->endOfYear()],
            '6' => $this->customRange($startDate, $endDate),
            '7' => [Carbon::yesterday(), Carbon::yesterday()],
            default => null,
        };
    }

    /**
     * The period before the selected one to compare it with, as exact start
     * and end times, or null when there is none ("Semua"). A running period
     * (today, this week, ...) is compared with the same stretch of the
     * previous one: today until now against yesterday until the same time.
     *
     * @return array{0: Carbon, 1: Carbon}|null
     */
    protected function comparisonRange(?string $time, ?string $startDate, ?string $endDate): ?array
    {
        $now = Carbon::now();

        return match ($time) {
            '1' => [$now->copy()->subDay()->startOfDay(), $now->copy()->subDay()],
            '7' => [Carbon::today()->subDays(2), Carbon::today()->subDays(2)->endOfDay()],
            '2' => [$now->copy()->subWeek()->startOfWeek(), $now->copy()->subWeek()],
            '3' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()],
            '4' => [$now->copy()->subYearNoOverflow()->startOfYear(), $now->copy()->subYearNoOverflow()],
            '6' => ($range = $this->customRange($startDate, $endDate))
                ? [
                    $range[0]->copy()->subDays((int) round($range[0]->diffInDays($range[1])) + 1)->startOfDay(),
                    $range[0]->copy()->subDay()->endOfDay(),
                ]
                : null,
            default => null,
        };
    }

    /**
     * "01/12/2026 00:00 - 01/12/2026 14:30", or dates only for whole days.
     *
     * @param  array{0: Carbon, 1: Carbon}  $range
     */
    protected function rangeText(array $range): string
    {
        [$start, $end] = $range;
        $wholeDays = $start->format('H:i:s') === '00:00:00' && $end->format('H:i:s') === '23:59:59';
        $format = $wholeDays ? 'd/m/Y' : 'd/m/Y H:i';

        return $wholeDays && $start->isSameDay($end)
            ? $start->format($format)
            : $start->format($format).' - '.$end->format($format);
    }

    /**
     * Customer name or phone number, or the receipt number: "INV-20261202-00123"
     * or the number alone ("123").
     */
    protected function applySearch(Builder $query, ?string $searchQuery): Builder
    {
        return $query->when($searchQuery, function (Builder $query) use ($searchQuery) {
            $query->where(function (Builder $query) use ($searchQuery) {
                $query->where('customer_name', 'like', '%'.$searchQuery.'%')
                    ->orWhere('customer_phone_number', 'like', '%'.$searchQuery.'%');

                if ($id = $this->invoiceId($searchQuery)) {
                    $query->orWhere('id', $id);
                }
            });
        });
    }

    /**
     * The transaction id in a receipt number (see Transaction::invoiceNumber).
     */
    protected function invoiceId(string $searchQuery): ?int
    {
        $searchQuery = trim($searchQuery);

        if (preg_match('/^INV-?\d{8}-?(\d{1,9})$/i', $searchQuery, $matches)) {
            return (int) $matches[1] ?: null;
        }

        return preg_match('/^\d{1,9}$/', $searchQuery) ? ((int) $searchQuery ?: null) : null;
    }

    /**
     * The custom date range as [start, end], or null when a date is missing or
     * not a valid Y-m-d date (bug #17). A reversed range is swapped.
     *
     * @return array{0: Carbon, 1: Carbon}|null
     */
    protected function customRange(?string $startDate, ?string $endDate): ?array
    {
        $start = $this->parseDate($startDate);
        $end = $this->parseDate($endDate);

        if (! $start || ! $end) {
            return null;
        }

        return $start->lte($end) ? [$start, $end] : [$end, $start];
    }

    protected function parseDate(?string $value): ?Carbon
    {
        if (blank($value)) {
            return null;
        }

        try {
            $date = Carbon::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }

        // Reject overflowing dates such as 2026-02-31.
        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }

    protected function timeAsText(?string $time, ?string $startDate, ?string $endDate): string
    {
        return match ($time) {
            '1' => 'Hari Ini ('.Carbon::now()->format('d/m/Y').')',
            '2' => 'Minggu Ini ('.Carbon::now()->startOfWeek()->format('d/m/Y').' - '.Carbon::now()->endOfWeek()->format('d/m/Y').')',
            '3' => 'Bulan Ini ('.Carbon::now()->startOfMonth()->format('d/m/Y').' - '.Carbon::now()->endOfMonth()->format('d/m/Y').')',
            '4' => 'Tahun Ini ('.Carbon::now()->startOfYear()->format('d/m/Y').' - '.Carbon::now()->endOfYear()->format('d/m/Y').')',
            '5' => 'Semua Waktu',
            '6' => ($range = $this->customRange($startDate, $endDate))
                ? $range[0]->format('d/m/Y').' - '.$range[1]->format('d/m/Y')
                : 'Semua Waktu (rentang tanggal kosong atau tidak valid)',
            '7' => 'Kemarin ('.Carbon::yesterday()->format('d/m/Y').')',
            default => 'Semua Waktu',
        };
    }
}
