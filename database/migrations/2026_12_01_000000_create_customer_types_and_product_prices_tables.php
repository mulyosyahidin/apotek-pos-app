<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Customer types become master data instead of the fixed general/medical enum.
 *
 * - customer_types: the list admins manage. Exactly one row is the default
 *   ("Umum"); its price is products.general_sell_price and every other type
 *   falls back to it when a product has no price of its own.
 * - product_prices: a product's price for a non-default type.
 * - transactions keep the chosen type's id plus a copy of its name, so
 *   renaming a type later does not rewrite old receipts and reports.
 *
 * The old transactions.customer_type and products.medical_sell_price columns
 * stay for now; a later migration drops them and makes customer_type_id required.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_types', function (Blueprint $table) {
            $table->smallIncrements('id');
            $table->string('name', 50)->unique();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('product_prices', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('product_id');
            $table->unsignedSmallInteger('customer_type_id');
            $table->decimal('price', 15, 2);
            $table->timestamps();

            $table->unique(['product_id', 'customer_type_id']);

            // A price has no meaning without its product, so it goes with it.
            $table->foreign('product_id')->references('id')->on('products')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
            // A type that still has prices cannot be hard-deleted; deactivate it instead.
            $table->foreign('customer_type_id')->references('id')->on('customer_types')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->unsignedSmallInteger('customer_type_id')->nullable()->after('customer_type');
            $table->string('customer_type_name', 50)->nullable()->after('customer_type_id');

            // Sales history must never disappear with a customer type (see bug #1).
            $table->foreign('customer_type_id')->references('id')->on('customer_types')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
        });

        $now = now();

        $generalId = DB::table('customer_types')->insertGetId([
            'name' => 'Umum',
            'is_default' => true,
            'is_active' => true,
            'sort_order' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $medicalId = DB::table('customer_types')->insertGetId([
            'name' => 'Medis',
            'is_default' => false,
            'is_active' => true,
            'sort_order' => 2,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Map existing sales to the new rows without touching anything else.
        DB::table('transactions')->where('customer_type', 'general')->update([
            'customer_type_id' => $generalId,
            'customer_type_name' => 'Umum',
        ]);

        DB::table('transactions')->where('customer_type', 'medical')->update([
            'customer_type_id' => $medicalId,
            'customer_type_name' => 'Medis',
        ]);

        // Copy medical prices, soft-deleted products included. A price of 0
        // (never filled in) or equal to the general price is left out: the
        // cashier then falls back to the general price, which is what those
        // products should cost.
        DB::table('product_prices')->insertUsing(
            ['product_id', 'customer_type_id', 'price', 'created_at', 'updated_at'],
            DB::table('products')
                ->selectRaw('id, ?, medical_sell_price, ?, ?', [$medicalId, $now, $now])
                ->where('medical_sell_price', '>', 0)
                ->whereColumn('medical_sell_price', '!=', 'general_sell_price')
        );
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropForeign(['customer_type_id']);
            $table->dropColumn(['customer_type_id', 'customer_type_name']);
        });

        Schema::dropIfExists('product_prices');
        Schema::dropIfExists('customer_types');
    }
};
