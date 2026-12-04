<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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

        $now = now();
        $classes = [
            ['name' => 'Obat Bebas', 'description' => 'Logo lingkaran hijau. Boleh dijual tanpa resep dokter.'],
            ['name' => 'Obat Bebas Terbatas', 'description' => 'Logo lingkaran biru. Boleh dijual tanpa resep, dengan tanda peringatan.'],
            ['name' => 'Obat Keras', 'description' => 'Logo lingkaran merah huruf K. Hanya dengan resep dokter.'],
            ['name' => 'Obat Wajib Apotek', 'description' => 'Obat keras yang boleh diserahkan apoteker tanpa resep, dalam jumlah terbatas.'],
            ['name' => 'Psikotropika', 'description' => 'Hanya dengan resep dokter dan wajib dilaporkan.'],
            ['name' => 'Narkotika', 'description' => 'Logo palang merah. Hanya dengan resep dokter dan wajib dilaporkan.'],
            ['name' => 'Jamu', 'description' => 'Obat bahan alam berdasarkan pengalaman turun-temurun.'],
            ['name' => 'Obat Herbal Terstandar', 'description' => 'Obat bahan alam yang sudah diuji praklinis.'],
            ['name' => 'Fitofarmaka', 'description' => 'Obat bahan alam yang sudah diuji praklinis dan klinis.'],
        ];

        foreach ($classes as $index => $class) {
            DB::table('drug_classes')->insert([
                ...$class,
                'is_active' => true,
                'sort_order' => $index + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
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
