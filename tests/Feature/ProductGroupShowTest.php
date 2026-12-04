<?php

use App\Enums\UserRole;
use App\Models\Product;
use App\Models\ProductGroup;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('detail grup hanya menampilkan produk dalam grup dan membatasi halaman ke 10 produk', function () {
    $this->withoutVite();
    $cashier = User::factory()->create(['role' => UserRole::CASHIER->value]);
    $group = ProductGroup::create(['name' => 'Vitamin', 'category' => 'obat']);
    $otherGroup = ProductGroup::create(['name' => 'Perban']);

    for ($index = 1; $index <= 11; $index++) {
        $group->products()->create([
            'name' => sprintf('Vitamin %02d', $index),
            'unit_id' => unitId(),
        ]);
    }

    $group->products()->create(['name' => 'Produk terhapus', 'unit_id' => unitId()])->delete();
    Product::create([
        'name' => 'Perban elastis',
        'unit_id' => unitId(),
        'product_group_id' => $otherGroup->id,
    ]);

    $this->actingAs($cashier)
        ->get(route('product-groups.show', $group))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ProductGroups/Show')
            ->where('productGroup.name', 'Vitamin')
            ->where('productGroup.category', 'obat')
            ->where('productGroup.status', 'active')
            ->where('products.total', 11)
            ->where('products.per_page', 10)
            ->where('products.data.0.name', 'Vitamin 01')
            ->has('products.data', 10));

    $this->get(route('product-groups.show', ['product_group' => $group, 'page' => 2]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('products.current_page', 2)
            ->where('products.data.0.name', 'Vitamin 11')
            ->has('products.data', 1));
});

test('hapus grup dari detail kembali ke daftar dan mempertahankan produk', function () {
    $admin = User::factory()->create(['role' => UserRole::ADMIN->value]);
    $cashier = User::factory()->create(['role' => UserRole::CASHIER->value]);
    $group = ProductGroup::create(['name' => 'Vitamin']);
    $product = $group->products()->create(['name' => 'Vitamin C', 'unit_id' => unitId()]);
    $deleteUrl = route('product-groups.destroy', $group);

    $this->actingAs($cashier)->delete($deleteUrl, ['from_detail' => true])->assertForbidden();

    $this->actingAs($admin)
        ->from(route('product-groups.show', $group))
        ->delete($deleteUrl, ['from_detail' => true])
        ->assertRedirect(route('product-groups.index'))
        ->assertSessionHas('success');

    $this->assertSoftDeleted($group);
    $this->assertNotSoftDeleted($product);
});
