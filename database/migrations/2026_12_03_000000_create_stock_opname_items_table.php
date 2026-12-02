<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lines of a stock opname (stock count): one per batch counted.
 *
 * system_stock is the batch's stock at the moment the line was counted.
 * Completing the opname applies counted_stock - system_stock to the batch's
 * current stock, so sales made between counting and completing are kept.
 *
 * A batch found on the shelf but unknown to the system is a line without
 * product_batch_id (is_new_batch); completing creates the batch from
 * batch_number, expire_date and purchase_price and stores its id here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_opname_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('stock_event_id');
            $table->unsignedSmallInteger('product_id');
            $table->unsignedBigInteger('product_batch_id')->nullable();
            $table->boolean('is_new_batch')->default(false);
            $table->string('batch_number', 32)->nullable();
            $table->date('expire_date')->nullable();
            $table->decimal('purchase_price', 15, 2)->nullable();
            $table->unsignedInteger('system_stock')->nullable();
            $table->unsignedInteger('counted_stock')->nullable();
            $table->string('note')->nullable();
            $table->timestamp('counted_at')->nullable();
            $table->foreignIdFor(\App\Models\User::class, 'counted_by')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamps();

            // A batch is counted once per opname (NULLs, i.e. new batches, may repeat).
            $table->unique(['stock_event_id', 'product_batch_id']);
            $table->index(['stock_event_id', 'product_id']);
            $table->foreign('stock_event_id')->references('id')->on('stock_events')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreign('product_batch_id')->references('id')->on('product_batches')->cascadeOnUpdate()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_opname_items');
    }
};
