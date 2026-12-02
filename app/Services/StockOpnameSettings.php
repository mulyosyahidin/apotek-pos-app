<?php

namespace App\Services;

use App\Enums\OpnameSalesBlock;
use App\Models\Setting;
use Throwable;

/**
 * Stock opname settings, stored in the settings table.
 */
class StockOpnameSettings
{
    public const BLOCK_SALES_KEY = 'stock_opname.block_sales';

    /**
     * Which sales are blocked while an opname draft is open. Defaults to the
     * products being counted; an unreadable setting also falls back to that.
     */
    public function salesBlock(): OpnameSalesBlock
    {
        try {
            $value = Setting::query()->where('key', self::BLOCK_SALES_KEY)->value('value');
        } catch (Throwable) {
            $value = null;
        }

        return OpnameSalesBlock::tryFrom((string) $value) ?? OpnameSalesBlock::PRODUCTS;
    }

    public function saveSalesBlock(OpnameSalesBlock $block): void
    {
        Setting::query()->updateOrCreate(['key' => self::BLOCK_SALES_KEY], ['value' => $block->value]);
    }
}
