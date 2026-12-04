<?php

namespace Database\Seeders;

use App\Models\DrugClass;
use Illuminate\Database\Seeder;

class DrugClassSeeder extends Seeder
{
    /**
     * The production entrypoint seeds on every container start, so the list
     * is only written into an empty table: classes an admin renamed,
     * reordered or deactivated are never overwritten or added back.
     */
    public function run(): void
    {
        if (DrugClass::query()->exists()) {
            return;
        }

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
            DrugClass::create([...$class, 'is_active' => true, 'sort_order' => $index + 1]);
        }
    }
}
