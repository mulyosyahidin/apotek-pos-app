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
        Schema::create('shelves', function (Blueprint $table) {
            $table->smallIncrements('id');
            $table->string('name', 50)->unique();
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // Only marks where a product is displayed: there is no stock per shelf,
        // and a product may be on several shelves.
        Schema::create('product_shelf', function (Blueprint $table) {
            $table->unsignedSmallInteger('product_id');
            $table->unsignedSmallInteger('shelf_id');

            $table->primary(['product_id', 'shelf_id']);
            $table->index('shelf_id');

            $table->foreign('product_id')->references('id')->on('products')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
            $table->foreign('shelf_id')->references('id')->on('shelves')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_shelf');
        Schema::dropIfExists('shelves');
    }
};
