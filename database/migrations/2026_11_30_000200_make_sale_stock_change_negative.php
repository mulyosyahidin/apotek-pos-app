<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bug #11 (docs/BUG.md): sales stored stock_change as before - after (positive for a
 * decrease) while stock updates stored after - before. Every row now uses
 * after - before, so a decrease is always negative and an increase always positive.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('product_stock_histories')
            ->where('transaction_type', 'sale')
            ->update(['stock_change' => DB::raw('stock_after - stock_before')]);
    }

    public function down(): void
    {
        DB::table('product_stock_histories')
            ->where('transaction_type', 'sale')
            ->update(['stock_change' => DB::raw('stock_before - stock_after')]);
    }
};
