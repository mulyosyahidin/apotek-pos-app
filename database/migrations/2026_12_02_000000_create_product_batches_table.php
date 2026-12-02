<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stock per batch (docs/stock-update-events-plan.md, stage 1).
 *
 * product_batches holds the real stock; products.stock stays as the sum of
 * a product's batches so lists and filters keep working. Every existing
 * product becomes one batch. transaction_item_batches records which batches
 * a sale line was taken from (FEFO), so the purchase price of what was sold
 * is known.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('product_id');
            $table->string('batch_number', 32)->nullable();
            $table->date('expire_date')->nullable();
            $table->unsignedInteger('stock')->default(0);
            $table->decimal('purchase_price', 15, 2)->default(0);
            $table->timestamps();

            $table->index(['product_id', 'expire_date']);
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnUpdate()->cascadeOnDelete();
        });

        Schema::create('transaction_item_batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('transaction_item_id');
            $table->unsignedBigInteger('product_batch_id')->nullable();
            $table->unsignedInteger('quantity');
            $table->decimal('purchase_price', 15, 2)->default(0);

            $table->foreign('transaction_item_id')->references('id')->on('transaction_items')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreign('product_batch_id')->references('id')->on('product_batches')->cascadeOnUpdate()->nullOnDelete();
        });

        // Every existing product (soft-deleted ones too) becomes one batch.
        DB::table('product_batches')->insertUsing(
            ['product_id', 'batch_number', 'expire_date', 'stock', 'purchase_price', 'created_at', 'updated_at'],
            DB::table('products')->select([
                'id', 'batch_number', 'expire_date', 'stock', 'purchase_price',
                DB::raw('CURRENT_TIMESTAMP'), DB::raw('CURRENT_TIMESTAMP'),
            ]),
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('transaction_item_batches');
        Schema::dropIfExists('product_batches');
    }
};
