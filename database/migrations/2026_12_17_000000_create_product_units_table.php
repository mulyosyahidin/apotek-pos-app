<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-unit products. A product's own unit (products.unit_id) is its base
 * unit, the smallest it is sold in; all stock stays counted in it. A package
 * (product_units) is another unit holding a whole number of base units, with
 * its own sell prices, e.g. Strip = 10 Tablet, Box = 100 Tablet.
 *
 * Existing products get no package, so they behave as before.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('product_units', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('product_id');
            $table->unsignedSmallInteger('unit_id');
            // How many base units one package holds; always more than 1.
            $table->unsignedInteger('factor');
            $table->decimal('general_sell_price', 15, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['product_id', 'unit_id']);

            // A package has no meaning without its product, so it goes with it.
            $table->foreign('product_id')->references('id')->on('products')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
            // A unit still used by a package cannot be hard-deleted; deactivate it instead.
            $table->foreign('unit_id')->references('id')->on('units')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
        });

        // A package's sell price for a non-default customer type; without a
        // row the package's general price is used.
        Schema::create('product_unit_prices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_unit_id');
            $table->unsignedSmallInteger('customer_type_id');
            $table->decimal('price', 15, 2);
            $table->timestamps();

            $table->unique(['product_unit_id', 'customer_type_id']);

            $table->foreign('product_unit_id')->references('id')->on('product_units')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
            // A type that still has prices cannot be hard-deleted; deactivate it instead.
            $table->foreign('customer_type_id')->references('id')->on('customer_types')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
        });

        // Counted in the smallest unit, stock can grow 10 to 100 times.
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('stock')->default(0)->change();
        });

        Schema::table('product_stock_histories', function (Blueprint $table) {
            $table->integer('stock_before')->default(0)->change();
            $table->integer('stock_after')->default(0)->change();
            $table->integer('stock_change')->default(0)->change();
        });

        // A sale line keeps the quantity and unit it was sold in, plus how many
        // base units that unit held at the time (1 for the base unit).
        Schema::table('transaction_items', function (Blueprint $table) {
            $table->integer('quantity')->change();
            $table->unsignedInteger('unit_factor')->default(1)->after('unit');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transaction_items', function (Blueprint $table) {
            $table->dropColumn('unit_factor');
            $table->smallInteger('quantity')->change();
        });

        Schema::table('product_stock_histories', function (Blueprint $table) {
            $table->smallInteger('stock_before')->default(0)->change();
            $table->smallInteger('stock_after')->default(0)->change();
            $table->smallInteger('stock_change')->default(0)->change();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->unsignedSmallInteger('stock')->default(0)->change();
        });

        Schema::dropIfExists('product_unit_prices');
        Schema::dropIfExists('product_units');
    }
};
