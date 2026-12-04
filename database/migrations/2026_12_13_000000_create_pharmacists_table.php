<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('pharmacists', function (Blueprint $table) {
            $table->smallIncrements('id');
            $table->string('name', 100);
            // Surat Izin Praktik Apoteker (SIPA).
            $table->string('license_number', 64)->unique();
            $table->date('license_expires_at')->nullable();
            $table->string('phone_number', 16)->nullable();
            // Apoteker Penanggung Jawab: at most one at a time.
            $table->boolean('is_responsible')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pharmacists');
    }
};
