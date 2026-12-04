<?php

namespace Database\Seeders;

use App\Models\DrugCategory;
use Illuminate\Database\Seeder;

class DrugCategorySeeder extends Seeder
{
    /**
     * A starting list of therapeutic categories. The production entrypoint
     * seeds on every container start, so the list is only written into an
     * empty table: an admin's changes are never overwritten or added back.
     */
    public function run(): void
    {
        if (DrugCategory::query()->exists()) {
            return;
        }

        $categories = [
            ['name' => 'Analgesik & Antipiretik', 'description' => 'Pereda nyeri dan penurun demam.'],
            ['name' => 'Antibiotik', 'description' => 'Untuk infeksi bakteri.'],
            ['name' => 'Antivirus & Antijamur', 'description' => 'Untuk infeksi virus dan jamur.'],
            ['name' => 'Antihistamin & Antialergi', 'description' => 'Untuk reaksi alergi.'],
            ['name' => 'Batuk, Pilek & Flu', 'description' => 'Obat batuk, dekongestan, dan obat flu.'],
            ['name' => 'Saluran Pernapasan', 'description' => 'Obat asma dan sesak napas.'],
            ['name' => 'Saluran Cerna', 'description' => 'Antasida, maag, diare, sembelit, dan mual.'],
            ['name' => 'Jantung & Hipertensi', 'description' => 'Obat jantung, darah tinggi, dan kolesterol.'],
            ['name' => 'Antidiabetes', 'description' => 'Obat penurun gula darah.'],
            ['name' => 'Saraf & Kejiwaan', 'description' => 'Obat saraf, antikejang, dan psikiatri.'],
            ['name' => 'Otot & Sendi', 'description' => 'Antiinflamasi, asam urat, dan pegal linu.'],
            ['name' => 'Hormon & Kontrasepsi', 'description' => 'Obat hormon dan alat kontrasepsi oral.'],
            ['name' => 'Kulit', 'description' => 'Salep, krim, dan obat luar untuk kulit.'],
            ['name' => 'Mata, Telinga & Mulut', 'description' => 'Tetes mata, tetes telinga, dan obat mulut.'],
            ['name' => 'Vitamin & Suplemen', 'description' => 'Vitamin, mineral, dan suplemen.'],
        ];

        foreach ($categories as $index => $category) {
            DrugCategory::create([...$category, 'is_active' => true, 'sort_order' => $index + 1]);
        }
    }
}
