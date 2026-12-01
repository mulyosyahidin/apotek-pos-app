<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The cash the customer handed over and the change given back, printed on the
 * receipt. Nullable: sales made before this migration never recorded them, so
 * their receipts leave the two lines out.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->decimal('paid_amount', 15, 2)->nullable()->after('total_items');
            $table->decimal('change_amount', 15, 2)->nullable()->after('paid_amount');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropColumn(['paid_amount', 'change_amount']);
        });
    }
};
