<?php

use App\Enums\UserRole;
use App\Models\Product;
use App\Models\Province;
use App\Models\Supplier;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('detail supplier menampilkan kontak dan produknya untuk admin', function () {
    $this->withoutVite();
    $admin = User::factory()->create(['role' => UserRole::ADMIN->value]);
    $cashier = User::factory()->create(['role' => UserRole::CASHIER->value]);
    $province = Province::create(['name' => 'Jawa Barat']);
    $regency = $province->regencies()->create(['name' => 'Bandung']);
    $supplier = Supplier::create([
        'name' => 'Supplier Uji',
        'phone_number' => '081234567890',
        'email' => 'supplier@example.test',
        'address' => 'Jl. Uji 1',
        'province_id' => $province->id,
        'regency_id' => $regency->id,
    ]);

    $supplier->products()->create(['name' => 'Vitamin', 'unit_id' => unitId()]);
    $supplier->products()->create(['name' => 'Produk terhapus', 'unit_id' => unitId()])->delete();
    Product::create(['name' => 'Produk tanpa supplier', 'unit_id' => unitId()]);

    $url = route('suppliers.show', $supplier);

    $this->actingAs($admin)
        ->get($url)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Suppliers/Show')
            ->where('supplier.name', 'Supplier Uji')
            ->where('supplier.phone_number', '081234567890')
            ->where('supplier.email', 'supplier@example.test')
            ->where('supplier.address', 'Jl. Uji 1')
            ->where('supplier.province.name', 'Jawa Barat')
            ->where('supplier.regency.name', 'Bandung')
            ->where('products.total', 1)
            ->where('products.per_page', 10)
            ->where('products.data.0.name', 'Vitamin')
            ->has('products.data', 1));

    $this->actingAs($cashier)->get($url)->assertForbidden();
});
