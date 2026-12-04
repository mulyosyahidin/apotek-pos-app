<?php

use App\Enums\UserRole;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('daftar produk menggabungkan filter dan membedakan tanggal kedaluwarsa', function () {
    $this->withoutVite();
    $this->freezeTime();
    $cashier = User::factory()->create(['role' => UserRole::CASHIER->value]);
    $supplier = Supplier::create(['name' => 'Supplier Uji']);

    foreach ([
        ['Vitamin A', 'active', 2, today()->addDay(), $supplier->id],
        ['Vitamin B', 'active', 2, today()->addDays(30), $supplier->id],
        ['Vitamin C', 'inactive', 2, today()->addDay(), $supplier->id],
        ['Vitamin D', 'active', 0, today()->addDay(), $supplier->id],
        ['Vitamin E', 'active', 2, today(), $supplier->id],
        ['Vitamin F', 'active', 2, today()->subDay(), $supplier->id],
        ['Vitamin G', 'active', 2, today()->addDays(31), $supplier->id],
        ['Vitamin H', 'active', 2, today()->addDay(), null],
        ['Produk Lain', 'active', 2, today()->addDay(), $supplier->id],
    ] as [$name, $status, $stock, $date, $supplierId]) {
        Product::create([
            'name' => $name,
            'unit_id' => unitId(),
            'status' => $status,
            'stock' => $stock,
            'expire_date' => $date,
            'supplier_id' => $supplierId,
        ]);
    }

    $this->actingAs($cashier)->get(route('products.index', [
        'status' => 'active',
        'stock' => 'available',
        'expiry' => 'soon',
        'supplier' => $supplier->id,
        'search' => 'Vitamin',
        'per_page' => 1,
        'page' => 2,
    ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Products/Index')
            ->where('meta.total_items', 2)
            ->where('meta.current_page', 2)
            ->where('items.0.name', 'Vitamin B'));

    $this->get(route('products.index', ['expiry' => 'today']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('items', 1)
            ->where('items.0.name', 'Vitamin E'));

    $this->get(route('products.index', ['supplier' => 'none']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('items', 1)
            ->where('items.0.name', 'Vitamin H'));
});
