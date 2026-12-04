<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Each seeder only fills an empty table, so these are safe on every start.
        $this->call([
            DrugClassSeeder::class,
            DrugCategorySeeder::class,
            UnitSeeder::class,
        ]);

        // The production entrypoint runs this seeder on every container start, so it
        // must only create the first admin of an empty install. Once any admin
        // exists (whatever its email), nothing is created.
        if (User::query()->where('role', UserRole::ADMIN->value)->exists()) {
            return;
        }

        User::create([
            'name' => 'Admin',
            'email' => 'admin@apotek.app',
            'role' => UserRole::ADMIN->value,
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
        ]);
    }
}
