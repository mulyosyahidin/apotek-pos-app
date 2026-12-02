<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The suppliers a product comes from; a product can have several.
 * products.supplier_id stays as the main supplier (set in the product form)
 * and is always one of them. A completed goods receipt adds its supplier and
 * sets last_received_at. Existing data is filled from both.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_supplier', function (Blueprint $table) {
            $table->unsignedSmallInteger('product_id');
            $table->unsignedSmallInteger('supplier_id');
            $table->date('last_received_at')->nullable();
            $table->timestamps();

            $table->primary(['product_id', 'supplier_id']);
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreign('supplier_id')->references('id')->on('suppliers')->cascadeOnUpdate()->cascadeOnDelete();
        });

        $now = now();

        DB::table('product_supplier')->insertUsing(
            ['product_id', 'supplier_id', 'created_at', 'updated_at'],
            DB::table('products')->whereNotNull('supplier_id')->select([
                'id', 'supplier_id', DB::raw("'".$now."'"), DB::raw("'".$now."'"),
            ]),
        );

        DB::table('stock_event_items')
            ->join('stock_events', 'stock_events.id', '=', 'stock_event_items.stock_event_id')
            ->where('stock_events.status', 'completed')
            ->whereNotNull('stock_events.supplier_id')
            ->groupBy('stock_event_items.product_id', 'stock_events.supplier_id')
            ->get([
                'stock_event_items.product_id',
                'stock_events.supplier_id',
                DB::raw('MAX(stock_events.event_date) as last_received_at'),
            ])
            ->each(fn ($row) => DB::table('product_supplier')->updateOrInsert(
                ['product_id' => $row->product_id, 'supplier_id' => $row->supplier_id],
                ['last_received_at' => $row->last_received_at, 'created_at' => $now, 'updated_at' => $now],
            ));
    }

    public function down(): void
    {
        Schema::dropIfExists('product_supplier');
    }
};
