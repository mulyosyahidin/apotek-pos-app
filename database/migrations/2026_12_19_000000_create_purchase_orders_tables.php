<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Purchase orders (Pemesanan / Surat Pesanan): what the pharmacy orders from
 * a supplier (PBF). An order does not change stock; goods come in through a
 * goods receipt.
 *
 * Flow: draft → (a cashier submits) waiting_approval → (an admin) ordered →
 * partially_received → completed, or closed by an admin when the rest will
 * not come; cancelled while nothing was received.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            // The order letter's number, given when it is ordered (so the
            // numbers of the letters sent out have no gaps for drafts thrown
            // away). Formatted by the admin's template.
            $table->string('number', 64)->nullable()->unique();
            // The running number in the number and the period it restarts in
            // (e.g. 2026-12 when it restarts monthly), to find the next one.
            $table->unsignedInteger('sequence')->nullable();
            $table->string('sequence_period', 16)->nullable();
            $table->string('status', 24)->default('draft');
            // supplier:<id> while a draft or waiting for approval, so a
            // supplier has one order being put together at a time; null after.
            $table->string('draft_key', 32)->nullable()->unique();
            $table->unsignedSmallInteger('supplier_id');
            $table->foreignId('user_id')->constrained()->cascadeOnUpdate()->restrictOnDelete();
            // The date on the order letter.
            $table->date('order_date');
            $table->string('note')->nullable();
            $table->timestamp('review_requested_at')->nullable();
            $table->foreignId('review_requested_by')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->string('review_note')->nullable();
            $table->timestamp('ordered_at')->nullable();
            $table->foreignId('ordered_by')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->string('close_note')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'supplier_id']);
            $table->index(['sequence_period', 'sequence']);

            // Suppliers are soft-deleted; a hard delete must not take orders with it.
            $table->foreign('supplier_id')->references('id')->on('suppliers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnUpdate()->cascadeOnDelete();
            $table->unsignedSmallInteger('product_id');
            // The package ordered in; null for the base unit. unit and
            // unit_factor are copies, as the letter was sent.
            $table->unsignedBigInteger('product_unit_id')->nullable();
            $table->string('unit', 30)->nullable();
            $table->unsignedInteger('unit_factor')->default(1);
            // In the line's unit.
            $table->unsignedInteger('quantity');
            // Estimated purchase price per the line's unit; the invoice has
            // the real one.
            $table->decimal('purchase_price', 15, 2)->nullable();
            $table->string('note')->nullable();
            $table->timestamps();

            // One line per product: change its quantity instead.
            $table->unique(['purchase_order_id', 'product_id']);

            $table->foreign('product_id')->references('id')->on('products')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->foreign('product_unit_id')->references('id')->on('product_units')
                ->cascadeOnUpdate()
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
    }
};
