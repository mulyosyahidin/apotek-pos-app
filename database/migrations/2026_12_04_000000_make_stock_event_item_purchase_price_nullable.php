<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A cashier receiving goods does not enter purchase prices: the line's price
 * stays empty until an admin approves the receipt and fills it in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_event_items', function (Blueprint $table) {
            $table->decimal('purchase_price', 15, 2)->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        DB::table('stock_event_items')->whereNull('purchase_price')->update(['purchase_price' => 0]);

        Schema::table('stock_event_items', function (Blueprint $table) {
            $table->decimal('purchase_price', 15, 2)->default(0)->change();
        });
    }
};
