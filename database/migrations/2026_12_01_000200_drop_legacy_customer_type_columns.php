<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Finish the move to customer types as master data (see
 * 2026_12_01_000000_create_customer_types_and_product_prices_tables):
 *
 * - transactions.customer_type_id becomes required: every sale has one.
 * - transactions.customer_type (the general/medical enum) is dropped;
 *   customer_type_id + customer_type_name replace it.
 * - products.medical_sell_price is dropped; product_prices replaces it.
 */
return new class extends Migration
{
    public function up(): void
    {
        $missing = DB::table('transactions')->whereNull('customer_type_id')->count();

        if ($missing > 0) {
            throw new RuntimeException(
                "{$missing} transaksi belum punya customer_type_id. Isi dulu sebelum menjalankan migrasi ini."
            );
        }

        Schema::table('transactions', function (Blueprint $table) {
            $table->unsignedSmallInteger('customer_type_id')->nullable(false)->change();
            $table->string('customer_type_name', 50)->nullable(false)->change();
            $table->dropColumn('customer_type');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('medical_sell_price');
        });
    }

    /**
     * Best-effort restore for rolling back to the previous release: the
     * default type maps back to "general" and every other type to "medical",
     * and medical_sell_price is rebuilt from the "Medis" prices (or the
     * general price when a product has none).
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('medical_sell_price', 15, 2)->default(0)->after('general_sell_price');
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->enum('customer_type', ['general', 'medical'])->nullable()->after('payment_type');
            $table->unsignedSmallInteger('customer_type_id')->nullable()->change();
            $table->string('customer_type_name', 50)->nullable()->change();
        });

        $defaultIds = DB::table('customer_types')->where('is_default', true)->pluck('id');

        DB::table('transactions')->whereIn('customer_type_id', $defaultIds)->update(['customer_type' => 'general']);
        DB::table('transactions')->whereNotIn('customer_type_id', $defaultIds)->update(['customer_type' => 'medical']);

        DB::table('products')->update(['medical_sell_price' => DB::raw('general_sell_price')]);

        $medicalId = DB::table('customer_types')->where('name', 'Medis')->value('id');

        if ($medicalId !== null) {
            DB::table('product_prices')
                ->where('customer_type_id', $medicalId)
                ->orderBy('id')
                ->each(fn ($price) => DB::table('products')
                    ->where('id', $price->product_id)
                    ->update(['medical_sell_price' => $price->price]));
        }
    }
};
