<?php

namespace App\Exports;

use App\Models\Transaction;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The transactions of a query, oldest first (date, then id), a chunk at a
 * time. Each chunk continues after the last row of the previous one instead
 * of skipping rows with OFFSET, so the last chunk of a long period is as fast
 * as the first (the date column is indexed).
 */
final class TransactionChunks
{
    public const SIZE = 1000;

    /**
     * @param  Builder<Transaction>  $transactions
     * @return Generator<int, Collection<int, Transaction>>
     */
    public static function of(Builder $transactions, int $size = self::SIZE): Generator
    {
        $last = null;

        do {
            $chunk = (clone $transactions)
                ->when($last, fn (Builder $query, Transaction $last) => $query->where(function (Builder $query) use ($last) {
                    $date = $last->getRawOriginal('date');

                    $query->where('transactions.date', '>', $date)
                        ->orWhere(fn (Builder $query) => $query
                            ->where('transactions.date', $date)
                            ->where('transactions.id', '>', $last->getKey()));
                }))
                ->orderBy('transactions.date')
                ->orderBy('transactions.id')
                ->limit($size)
                ->get();

            if ($chunk->isNotEmpty()) {
                yield $chunk;
                $last = $chunk->last();
            }
        } while ($chunk->count() === $size);
    }
}
