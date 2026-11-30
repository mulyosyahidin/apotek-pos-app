<?php

namespace App\Http\Controllers;

use App\Exports\ReportsExport;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        $perPage = $this->perPage();
        $time = $request->get('time');
        $startDate = $request->get('start_date');
        $endDate = $request->get('end_date');
        $searchQuery = $request->get('search');

        $baseQuery = $this->filteredTransactionsQuery($time, $startDate, $endDate);
        $totalSales = (clone $baseQuery)->sum('total_price');
        $reports = $this->applySearch($baseQuery, $searchQuery)
            ->with('cashier')
            ->latest()
            ->paginate($perPage);

        return Inertia::render('Reports/Index', [
            'time' => $time,
            'defaultStartDate' => $startDate,
            'defaultEndDate' => $endDate,
            'totalSales' => $totalSales,
            'items' => $reports->items(),
            'meta' => [
                'current_page' => $reports->currentPage(),
                'total_pages' => $reports->lastPage(),
                'per_page' => $reports->perPage(),
                'total_items' => $reports->total(),
            ],
            'timeAsText' => $this->timeAsText($time, $startDate, $endDate),
            'searchQuery' => $searchQuery,
            'defaultPerPage' => $perPage,
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        // PhpSpreadsheet keeps worksheet cells in memory; ~30k rows needs more than 128M.
        ini_set('memory_limit', '512M');

        $time = $request->get('time');
        $startDate = $request->get('start_date');
        $endDate = $request->get('end_date');
        $searchQuery = $request->get('search');

        $query = $this->applySearch(
            $this->filteredTransactionsQuery($time, $startDate, $endDate),
            $searchQuery,
        )
            ->with('cashier')
            ->latest('id');

        $filename = 'laporan-penjualan-'.now()->format('Y-m-d-His').'.xlsx';

        return Excel::download(new ReportsExport($query), $filename);
    }

    public function show(Transaction $transaction)
    {
        // Include soft-deleted products: the sale history must still show what was sold.
        $transaction->load([
            'items.product' => fn ($query) => $query->withTrashed(),
            'cashier',
        ]);

        return Inertia::render('Reports/Show', [
            'transaction' => $transaction,
        ]);
    }

    private function filteredTransactionsQuery(?string $time, ?string $startDate, ?string $endDate): Builder
    {
        // time
        // 1: hari ini
        // 2: minggu ini
        // 3: bulan ini
        // 4: tahun ini
        // 5: semua
        // 6: custom
        // 7: kemarin

        $query = Transaction::query();

        if ($time == '1') {
            $query->whereBetween('date', [Carbon::today()->startOfDay(), Carbon::today()->endOfDay()]);
        } elseif ($time == '2') {
            $query->whereBetween('date', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()]);
        } elseif ($time == '3') {
            $query->whereBetween('date', [Carbon::now()->startOfMonth(), Carbon::now()->endOfMonth()]);
        } elseif ($time == '4') {
            $query->whereBetween('date', [Carbon::now()->startOfYear(), Carbon::now()->endOfYear()]);
        } elseif ($time == '6') {
            // Without a complete, valid range the report is not filtered (see timeAsText).
            if ($range = $this->customRange($startDate, $endDate)) {
                $query->whereBetween('date', [$range[0]->startOfDay(), $range[1]->endOfDay()]);
            }
        } elseif ($time == '7') {
            $query->whereBetween('date', [Carbon::yesterday()->startOfDay(), Carbon::yesterday()->endOfDay()]);
        }

        return $query;
    }

    private function applySearch(Builder $query, ?string $searchQuery): Builder
    {
        return $query->when($searchQuery, function (Builder $query) use ($searchQuery) {
            $query->where(function (Builder $query) use ($searchQuery) {
                $query->where('customer_name', 'like', '%'.$searchQuery.'%')
                    ->orWhere('customer_phone_number', 'like', '%'.$searchQuery.'%');
            });
        });
    }

    /**
     * The custom date range as [start, end], or null when a date is missing or
     * not a valid Y-m-d date (bug #17). A reversed range is swapped.
     *
     * @return array{0: Carbon, 1: Carbon}|null
     */
    private function customRange(?string $startDate, ?string $endDate): ?array
    {
        $start = $this->parseDate($startDate);
        $end = $this->parseDate($endDate);

        if (! $start || ! $end) {
            return null;
        }

        return $start->lte($end) ? [$start, $end] : [$end, $start];
    }

    private function parseDate(?string $value): ?Carbon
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

    private function timeAsText(?string $time, ?string $startDate, ?string $endDate): string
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
