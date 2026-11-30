<?php

use App\Enums\UserRole;
use App\Models\Product;
use App\Models\Product_stock_history;
use App\Models\User;

// Bug #3 (docs/BUG.md): editing a product must not overwrite stock changes
// (sales) made while the edit form was open.

function editableProduct(array $attributes = []): Product
{
    return Product::create(array_merge([
        'batch_number' => 'BATCH-UJI',
        'pbf_number' => 'PBF-UJI',
        'name' => 'Produk Uji',
        'stock' => 10,
        'unit' => 'Botol',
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
        'unit' => $product->unit,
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

    $history = Product_stock_history::sole();
    expect($history->stock_before)->toBe(7)
        ->and($history->stock_after)->toBe(7);
});

test('stok yang diubah ditolak jika stok di database berubah sejak form dibuka', function () {
    $product = editableProduct(['stock' => 10]);
    $product->update(['stock' => 7]);

    $this->actingAs($this->admin)
        ->from(route('products.edit', $product))
        ->put(route('products.update', $product), editForm($product, stock: 50, originalStock: 10, overrides: [
            'name' => 'Tidak Boleh Tersimpan',
        ]))
        ->assertRedirect(route('products.edit', $product))
        ->assertSessionHasErrors(['stock' => 'Stok produk sudah berubah menjadi 7 sejak form dibuka (ada transaksi lain). Muat ulang halaman, periksa stok, lalu simpan lagi.']);

    $product->refresh();
    expect($product->stock)->toBe(7)
        ->and($product->name)->toBe('Produk Uji')
        ->and(Product_stock_history::count())->toBe(0);
});

test('stok yang diubah disimpan jika stok di database belum berubah', function () {
    $product = editableProduct(['stock' => 10]);

    $this->actingAs($this->admin)
        ->put(route('products.update', $product), editForm($product, stock: 25, originalStock: 10))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    expect($product->fresh()->stock)->toBe(25);

    $history = Product_stock_history::sole();
    expect($history->stock_before)->toBe(10)
        ->and($history->stock_after)->toBe(25)
        ->and($history->stock_change)->toBe(15);
});

test('request tanpa original_stock tetap bisa mengubah stok', function () {
    $product = editableProduct(['stock' => 10]);

    $form = editForm($product, stock: 12, originalStock: 0);
    unset($form['original_stock']);

    $this->actingAs($this->admin)
        ->put(route('products.update', $product), $form)
        ->assertSessionHasNoErrors();

    expect($product->fresh()->stock)->toBe(12);
});
