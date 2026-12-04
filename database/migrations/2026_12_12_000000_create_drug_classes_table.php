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
        Schema::create('drug_classes', function (Blueprint $table) {
            $table->smallIncrements('id');
            $table->string('name', 50)->unique();
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('products', function (Blueprint $table) {
            // Existing products start without a class: guessing one (e.g.
            // "Obat Bebas" for a prescription drug) would be worse than none.
            $table->unsignedSmallInteger('drug_class_id')->nullable()->after('product_group_id');

            // A class still used by products cannot be hard-deleted; deactivate it instead.
            $table->foreign('drug_class_id')->references('id')->on('drug_classes')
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
            $table->dropForeign(['drug_class_id']);
            $table->dropColumn('drug_class_id');
        });

        Schema::dropIfExists('drug_classes');
    }
};
