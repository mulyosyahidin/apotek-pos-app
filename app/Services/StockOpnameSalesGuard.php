<?php

namespace App\Services;

use App\Enums\OpnameSalesBlock;
use App\Enums\StockEventType;
use App\Models\Product;
use App\Models\StockEvent;

/**
 * Decides whether a sale is blocked by an open stock opname draft, following
 * the setting (none, the products being counted, or every sale).
 */
class StockOpnameSalesGuard
{
    public function __construct(private StockOpnameSettings $settings) {}

    /**
     * The open opname and the block mode, or null when nothing is blocked.
     *
     * @return array{mode: string, label: string, number: string, event_id: int}|null
     */
    public function activeBlock(): ?array
    {
        $mode = $this->settings->salesBlock();

        if ($mode === OpnameSalesBlock::NONE) {
            return null;
        }

        $draft = $this->draft();

        return $draft ? [
            'mode' => $mode->value,
            'label' => $mode->label(),
            'number' => $draft->number,
            'event_id' => $draft->id,
        ] : null;
    }

    /**
     * Why these products cannot be sold now, or null when they can.
     *
     * @param  iterable<int>  $productIds
     */
    public function blockedMessage(iterable $productIds): ?string
    {
        $mode = $this->settings->salesBlock();

        if ($mode === OpnameSalesBlock::NONE) {
            return null;
        }

        $draft = $this->draft();

        if (! $draft) {
            return null;
        }

        if ($mode === OpnameSalesBlock::ALL) {
            return 'Penjualan dihentikan sementara: stok opname '.$draft->number.' sedang berjalan. Tunggu sampai admin menyelesaikan atau membatalkannya.';
        }

        $counted = $draft->opnameItems()
            ->whereIn('product_id', collect($productIds)->all())
            ->distinct()
            ->pluck('product_id');

        if ($counted->isEmpty()) {
            return null;
        }

        $names = Product::withTrashed()->whereKey($counted)->orderBy('name')->pluck('name')->implode(', ');

        return 'Produk '.$names.' sedang dihitung di stok opname '.$draft->number.' dan belum bisa dijual sampai stok opname selesai.';
    }

    private function draft(): ?StockEvent
    {
        return StockEvent::where('draft_type', StockEventType::STOCK_OPNAME->value)->first();
    }
}
