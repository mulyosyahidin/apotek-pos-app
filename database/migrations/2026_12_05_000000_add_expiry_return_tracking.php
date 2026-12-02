<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Expiry monitoring (see App\Services\ExpiryMonitor): how long before expiry
 * a supplier still accepts a return, and the return follow-up of each batch.
 * Neither changes stock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            // NULL means the default of App\Services\ExpirySettings.
            $table->unsignedTinyInteger('return_months_before_expiry')->nullable();
        });

        Schema::table('product_batches', function (Blueprint $table) {
            // NULL means not followed up yet (App\Enums\BatchReturnStatus).
            $table->string('return_status', 16)->nullable();
            $table->string('return_note')->nullable();
            $table->timestamp('return_updated_at')->nullable();
            $table->foreignId('return_updated_by')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();

            $table->index(['expire_date', 'stock']);
        });
    }

    public function down(): void
    {
        Schema::table('product_batches', function (Blueprint $table) {
            $table->dropIndex(['expire_date', 'stock']);
            $table->dropConstrainedForeignId('return_updated_by');
            $table->dropColumn(['return_status', 'return_note', 'return_updated_at']);
        });

        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn('return_months_before_expiry');
        });
    }
};
