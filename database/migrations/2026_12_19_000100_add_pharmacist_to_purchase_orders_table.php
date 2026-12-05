<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The pharmacist who signs the order letter, picked when the order is
 * ordered. Name and license number are copies, as printed, so a reprint
 * shows the same signer after the master data changes.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->unsignedSmallInteger('pharmacist_id')->nullable()->after('ordered_by');
            $table->string('pharmacist_name', 100)->nullable()->after('pharmacist_id');
            $table->string('pharmacist_license', 64)->nullable()->after('pharmacist_name');

            $table->foreign('pharmacist_id')->references('id')->on('pharmacists')
                ->cascadeOnUpdate()
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropForeign(['pharmacist_id']);
            $table->dropColumn(['pharmacist_id', 'pharmacist_name', 'pharmacist_license']);
        });
    }
};
