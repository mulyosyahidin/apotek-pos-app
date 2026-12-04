<?php

namespace Database\Seeders;

use App\Models\Unit;
use Illuminate\Database\Seeder;

class UnitSeeder extends Seeder
{
    /**
     * A starting list for a new install. An existing install gets its units
     * from the names its products used (see the create_units_table
     * migration). The production entrypoint seeds on every container start,
     * so the list is only written into an empty table.
     */
    public function run(): void
    {
        if (Unit::query()->exists()) {
            return;
        }

        $units = [
            'Tablet', 'Kapsul', 'Kaplet', 'Strip', 'Blister', 'Botol', 'Tube', 'Sachet',
            'Ampul', 'Vial', 'Pot', 'Pen', 'Box', 'Kotak', 'Pack', 'Bungkus', 'PCS',
            'Buah', 'Lembar', 'Roll', 'Set',
        ];

        foreach ($units as $index => $name) {
            Unit::create(['name' => $name, 'is_active' => true, 'sort_order' => $index + 1]);
        }
    }
}
