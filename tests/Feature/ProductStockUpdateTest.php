<?php

use App\Enums\UserRole;
use App\Models\Product;
use App\Models\ProductStockHistory;
use App\Models\User;

// Bug #3 (docs/BUG.md): editing a product must not overwrite stock changes
// (sales) made while the edit form was open. Stock itself is no longer
// editable in the form (bug #13); it only changes through sales and stock events.

function editableProduct(array $attributes = []): Product
{
    return Product::create(array_merge([
        'batch_number' => 'BATCH-UJI',
        'pbf_number' => 'PBF-UJI',
        'name' => 'Produk Uji',
        'stock' => 10,
        'unit_id' => unitId(),
        'type' => 'obat',
        'status' => 'active',
        'purchase_price' => 20000,
        'general_sell_price' => 38000,
        'medical_sell_price' => 34400,
    ], $attributes));
}

function editForm(Product $product, int $stock, int $originalStock, array $overrides = []): array
{
    return array_merge([
        'batch_number' => $product->batch_number,
        'pbf_number' => $product->pbf_number,
        'barcode_content' => null,
        'name' => $product->name,
        'stock' => $stock,
        'original_stock' => $originalStock,
        'unit_id' => $product->unit_id,
        'type' => $product->type,
        'expire_date' => null,
        'status' => $product->status,
        'purchase_price' => $product->purchase_price,
        'general_sell_price' => $product->general_sell_price,
        'medical_sell_price' => $product->medical_sell_price,
        'supplier_id' => null,
        'product_group_id' => null,
    ], $overrides);
}

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => UserRole::ADMIN->value]);
});

test('stok yang tidak diubah di form tidak menimpa penjualan yang terjadi saat form terbuka', function () {
    $product = editableProduct(['stock' => 10]);

    // Form opened at stock 10, then 3 were sold elsewhere.
    $product->update(['stock' => 7]);

    $this->actingAs($this->admin)
        ->from(route('products.edit', $product))
        ->put(route('products.update', $product), editForm($product, stock: 10, originalStock: 10, overrides: [
            'name' => 'Nama Baru',
        ]))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    $product->refresh();
    expect($product->stock)->toBe(7)
        ->and($product->name)->toBe('Nama Baru');

    // Stock did not change, so no stock history is recorded (bug #12).
    expect(ProductStockHistory::count())->toBe(0);
});
