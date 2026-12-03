<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When the queued job started on an export, so its history can show how
     * long the job took (without the time it waited in the queue).
     */
    public function up(): void
    {
        Schema::table('report_exports', function (Blueprint $table) {
            $table->timestamp('started_at')->nullable()->after('error_message');
        });
    }

    public function down(): void
    {
        Schema::table('report_exports', function (Blueprint $table) {
            $table->dropColumn('started_at');
        });
    }
};
