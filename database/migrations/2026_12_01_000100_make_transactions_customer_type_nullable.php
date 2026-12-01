<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * New sales store customer_type_id + customer_type_name. The old enum column
 * only knows general/medical, so it cannot describe a type an admin adds
 * later; new sales leave it empty. Existing rows keep their value until a
 * later migration drops the column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->enum('customer_type', ['general', 'medical'])->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->enum('customer_type', ['general', 'medical'])->default('general')->change();
        });
    }
};
