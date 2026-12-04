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
        Schema::create('drug_categories', function (Blueprint $table) {
            $table->smallIncrements('id');
            $table->string('name', 50)->unique();
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('products', function (Blueprint $table) {
            // Existing products start without a category; they are filled in over time.
            $table->unsignedSmallInteger('drug_category_id')->nullable()->after('drug_class_id');

            // A category still used by products cannot be hard-deleted; deactivate it instead.
            $table->foreign('drug_category_id')->references('id')->on('drug_categories')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropForeign(['drug_category_id']);
            $table->dropColumn('drug_category_id');
        });

        Schema::dropIfExists('drug_categories');
    }
};
