<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Payment methods (Tunai, QRIS, Transfer, ...) become master data.
 *
 * This is how the customer paid, not whether the sale is paid off:
 * transactions.payment_type (paid-off / debt) stays as it is.
 *
 * - payment_methods: the list admins manage. Exactly one row is the default
 *   ("Tunai"), preselected at the cashier. gives_change marks a method where
 *   the customer hands over money and gets change back; for the others the
 *   payment is always the exact total.
 * - transactions keep the chosen method's id plus a copy of its name, so
 *   renaming a method later does not rewrite old receipts and reports.
 *   Every existing sale was paid in cash, so it gets "Tunai".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->smallIncrements('id');
            $table->string('name', 50)->unique();
            $table->boolean('gives_change')->default(false);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->unsignedSmallInteger('payment_method_id')->nullable()->after('payment_type');
            $table->string('payment_method_name', 50)->nullable()->after('payment_method_id');

            // Sales history must never disappear with a payment method.
            $table->foreign('payment_method_id')->references('id')->on('payment_methods')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
        });

        $now = now();
        $methods = [
            ['name' => 'Tunai', 'gives_change' => true, 'is_default' => true],
            ['name' => 'QRIS', 'gives_change' => false, 'is_default' => false],
            ['name' => 'Transfer Bank', 'gives_change' => false, 'is_default' => false],
            ['name' => 'Kartu Debit', 'gives_change' => false, 'is_default' => false],
        ];

        foreach ($methods as $index => $method) {
            DB::table('payment_methods')->insert([
                ...$method,
                'is_active' => true,
                'sort_order' => $index + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $cashId = DB::table('payment_methods')->where('name', 'Tunai')->value('id');

        DB::table('transactions')->whereNull('payment_method_id')->update([
            'payment_method_id' => $cashId,
            'payment_method_name' => 'Tunai',
        ]);
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropForeign(['payment_method_id']);
            $table->dropColumn(['payment_method_id', 'payment_method_name']);
        });

        Schema::dropIfExists('payment_methods');
    }
};
