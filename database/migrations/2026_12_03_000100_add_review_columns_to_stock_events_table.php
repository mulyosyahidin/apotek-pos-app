<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stock opname review: a counter hands the counted opname to an admin
 * (status in_review). review_note holds the admin's note when the opname is
 * sent back for recounting.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_events', function (Blueprint $table) {
            $table->timestamp('review_requested_at')->nullable()->after('completed_at');
            $table->foreignIdFor(\App\Models\User::class, 'review_requested_by')->nullable()->after('review_requested_at')
                ->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->string('review_note')->nullable()->after('review_requested_by');
        });
    }

    public function down(): void
    {
        Schema::table('stock_events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('review_requested_by');
            $table->dropColumn(['review_requested_at', 'review_note']);
        });
    }
};
