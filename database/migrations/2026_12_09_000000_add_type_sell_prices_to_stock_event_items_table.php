<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * New sell prices for the non-default customer types on a goods receipt
     * line, as { customer_type_id: price }. Completing the receipt sets them
     * as the product's prices for those types; a type left out keeps its price.
     */
    public function up(): void
    {
        Schema::table('stock_event_items', function (Blueprint $table) {
            $table->json('type_sell_prices')->nullable()->after('sell_price');
        });
    }

    public function down(): void
    {
        Schema::table('stock_event_items', function (Blueprint $table) {
            $table->dropColumn('type_sell_prices');
        });
    }
};
