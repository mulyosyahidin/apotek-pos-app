<?php

use App\Enums\UserRole;
use App\Models\Supplier;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('daftar supplier menggabungkan filter status dengan pencarian dan paginasi', function () {
    $this->withoutVite();
    $admin = User::factory()->create(['role' => UserRole::ADMIN->value]);

    for ($index = 1; $index <= 16; $index++) {
        Supplier::create(['name' => "Supplier Uji $index", 'status' => 'inactive']);
    }
    Supplier::create(['name' => 'Supplier Uji Aktif', 'status' => 'active']);
    Supplier::create(['name' => 'Pemasok Lain', 'status' => 'inactive']);

    $this->actingAs($admin)->get(route('suppliers.index', [
        'status' => 'inactive',
        'search' => 'Supplier Uji',
        'page' => 2,
    ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Suppliers/Index')
            ->where('status', 'inactive')
            ->where('searchQuery', 'Supplier Uji')
            ->where('meta.current_page', 2)
            ->where('meta.total_items', 16)
            ->has('items', 1)
            ->where('items.0.name', 'Supplier Uji 16'));
});
