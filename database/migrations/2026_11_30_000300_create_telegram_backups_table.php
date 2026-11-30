<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A log of the daily database backups sent to Telegram. The Telegram Bot API
 * cannot list a channel's past messages, so the app records each send itself
 * (including the Telegram file id, which lets the backup page download it again).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_backups', function (Blueprint $table) {
            $table->id();
            $table->string('filename');
            $table->unsignedBigInteger('file_size')->nullable();
            $table->string('status', 16);
            $table->unsignedBigInteger('telegram_message_id')->nullable();
            $table->string('telegram_file_id')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_backups');
    }
};
