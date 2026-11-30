<?php

use App\Enums\UserRole;
use App\Models\Product_group;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('daftar grup menggabungkan filter kategori dan status dengan pencarian dan paginasi', function () {
    $this->withoutVite();
    $cashier = User::factory()->create(['role' => UserRole::CASHIER->value]);

    Product_group::create(['name' => 'Vitamin A', 'category' => 'obat']);
    $second = Product_group::create(['name' => 'Vitamin B', 'category' => 'obat']);
    Product_group::create(['name' => 'Vitamin C', 'category' => 'obat', 'status' => 'inactive']);
    Product_group::create(['name' => 'Vitamin D', 'category' => 'bhp']);
    Product_group::create(['name' => 'Produk tanpa kategori']);
    Product_group::create(['name' => 'Obat lain', 'category' => 'obat']);

    $this->actingAs($cashier)->get(route('product-groups.index', [
        'category' => 'obat',
        'status' => 'active',
        'search' => 'Vitamin',
        'per_page' => 1,
        'page' => 2,
    ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ProductGroups/Index')
            ->where('filters.category', 'obat')
            ->where('filters.status', 'active')
            ->where('searchQuery', 'Vitamin')
            ->where('meta.total_items', 2)
            ->where('meta.current_page', 2)
            ->has('items', 1)
            ->where('items.0.id', $second->id));

    $this->get(route('product-groups.index', ['category' => 'none']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.category', 'none')
            ->has('items', 1)
            ->where('items.0.name', 'Produk tanpa kategori'));
});
