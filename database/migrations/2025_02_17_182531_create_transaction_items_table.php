<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('transaction_items', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('transaction_id')->nullable();
            $table->unsignedSmallInteger('product_id')->nullable();
            $table->decimal('price', 15, 2);
            $table->smallInteger('quantity');
            // The fixed unit list of the time; units are master data since 2026_12_15.
            $table->enum('unit', ['Ball', 'Botol', 'Box', 'Buah', 'Bungkus', 'Cup', 'Fls', 'Galon', 'Kg', 'Kit', 'Kotak', 'Lembar', 'Liter', 'Lusin', 'Pack', 'PCS', 'Pot', 'Psg', 'Rim', 'Roll', 'Sack', 'Set', 'Tabung', 'Tube', 'Vial', 'Tablet', 'Ampul', 'Kolf', 'Syringe', 'Pen', 'Blister', 'Sachet', 'Stp', 'Str']);

            $table->foreign('transaction_id')->references('id')->on('transactions')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnUpdate()->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transaction_items');
    }
};
