<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stock events (docs/stock-update-events-plan.md, stage 2). An event is a
 * draft until it is completed; only completing it changes stock.
 *
 * draft_type holds the event type while the event is a draft and NULL
 * afterwards. Its unique index allows at most one draft per type, even when
 * two users create one at the same moment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_events', function (Blueprint $table) {
            $table->id();
            $table->string('type', 32);
            $table->string('status', 16)->default('draft');
            $table->string('draft_type', 32)->nullable()->unique();
            $table->foreignIdFor(\App\Models\User::class)->constrained()->cascadeOnUpdate();
            $table->unsignedSmallInteger('supplier_id')->nullable();
            $table->string('reference_number', 64)->nullable();
            $table->date('event_date');
            $table->string('note')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['type', 'status']);
            $table->foreign('supplier_id')->references('id')->on('suppliers')->cascadeOnUpdate()->nullOnDelete();
        });

        Schema::create('stock_event_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('stock_event_id');
            $table->unsignedSmallInteger('product_id');
            $table->string('batch_number', 32);
            $table->date('expire_date')->nullable();
            $table->unsignedInteger('quantity');
            $table->decimal('purchase_price', 15, 2)->default(0);
            // When filled, completing the event also sets the product's general sell price.
            $table->decimal('sell_price', 15, 2)->nullable();
            $table->timestamps();

            $table->foreign('stock_event_id')->references('id')->on('stock_events')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnUpdate()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_event_items');
        Schema::dropIfExists('stock_events');
    }
};
