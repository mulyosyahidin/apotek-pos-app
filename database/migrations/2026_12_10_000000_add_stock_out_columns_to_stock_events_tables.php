<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stock out (Barang Keluar, see App\Services\StockOutService): stock leaving
 * for another reason than a sale, e.g. destroyed near its expiry.
 *
 * stock_events.reason holds the App\Enums\StockOutReason of the event and
 * stock_events.disposal the details of a destruction for its report (method,
 * place, responsible pharmacist, witnesses). stock_event_items.note is a
 * remark per batch.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_events', function (Blueprint $table) {
            $table->string('reason', 16)->nullable()->after('type');
            $table->json('disposal')->nullable()->after('note');
        });

        Schema::table('stock_event_items', function (Blueprint $table) {
            $table->string('note')->nullable()->after('quantity');
        });
    }

    public function down(): void
    {
        Schema::table('stock_event_items', function (Blueprint $table) {
            $table->dropColumn('note');
        });

        Schema::table('stock_events', function (Blueprint $table) {
            $table->dropColumn(['reason', 'disposal']);
        });
    }
};
