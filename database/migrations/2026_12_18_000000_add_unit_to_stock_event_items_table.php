<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A goods receipt line may be received in a package of its product (e.g. Box
 * = 100 Tablet): its quantity and purchase price are per that unit. The line
 * keeps the unit's name and how many base units it held, so a completed
 * receipt still reads right after the package changes. Completing the receipt
 * adds quantity x unit_factor base units to the stock.
 *
 * Existing lines are in the base unit (factor 1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_event_items', function (Blueprint $table) {
            $table->unsignedBigInteger('product_unit_id')->nullable()->after('product_batch_id');
            $table->string('unit', 30)->nullable()->after('product_unit_id');
            $table->unsignedInteger('unit_factor')->default(1)->after('unit');

            // A package removed from its product leaves the line with its copy;
            // an open receipt with such a line cannot be completed.
            $table->foreign('product_unit_id')->references('id')->on('product_units')
                ->nullOnDelete()
                ->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::table('stock_event_items', function (Blueprint $table) {
            $table->dropForeign(['product_unit_id']);
            $table->dropColumn(['product_unit_id', 'unit', 'unit_factor']);
        });
    }
};
