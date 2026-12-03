<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sales report Excel exports, made by a queued job (they can take a while
     * for a long period) and kept for download.
     */
    public function up(): void
    {
        Schema::create('report_exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Report tab exported (overview, daily, products, transactions).
            $table->string('tab');
            // Period and filters of the tab, as sent by the report page.
            $table->json('filters');
            // "Hari Ini (03/12/2026)", fixed when the export was requested.
            $table->string('period_text');
            $table->string('filename');
            $table->string('path');
            $table->string('status')->default('pending');
            $table->unsignedBigInteger('file_size')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_exports');
    }
};
