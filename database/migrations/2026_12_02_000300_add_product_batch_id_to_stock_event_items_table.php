<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The batch a completed receipt line went into, so a later return to the
 * supplier knows which batch to take the goods from. Filled on completion;
 * lines of receipts completed before this migration are matched by product,
 * batch number and expiry.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_event_items', function (Blueprint $table) {
            $table->unsignedBigInteger('product_batch_id')->nullable()->after('product_id');

            $table->foreign('product_batch_id')->references('id')->on('product_batches')->cascadeOnUpdate()->nullOnDelete();
        });

        DB::table('stock_event_items')
            ->join('stock_events', 'stock_events.id', '=', 'stock_event_items.stock_event_id')
            ->where('stock_events.status', 'completed')
            ->orderBy('stock_event_items.id')
            ->get(['stock_event_items.id', 'stock_event_items.product_id', 'stock_event_items.batch_number', 'stock_event_items.expire_date'])
            ->each(function ($item) {
                $batchId = DB::table('product_batches')
                    ->where('product_id', $item->product_id)
                    ->where('batch_number', $item->batch_number)
                    ->when(
                        $item->expire_date === null,
                        fn ($query) => $query->whereNull('expire_date'),
                        fn ($query) => $query->where('expire_date', $item->expire_date),
                    )
                    ->orderBy('id')
                    ->value('id');

                DB::table('stock_event_items')->where('id', $item->id)->update(['product_batch_id' => $batchId]);
            });
    }

    public function down(): void
    {
        Schema::table('stock_event_items', function (Blueprint $table) {
            $table->dropForeign(['product_batch_id']);
            $table->dropColumn('product_batch_id');
        });
    }
};
