<?php

use App\Enums\StockTransactionType;
use App\Enums\UserRole;
use App\Models\CustomerType;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductGroup;
use App\Models\ProductStockHistory;
use App\Models\Supplier;
use App\Models\TransactionItemBatch;
use App\Models\User;

// Stock per batch (docs/stock-update-events-plan.md, stage 1): stock lives in
// product_batches, sales take it first-expired-first-out, and the product form
// cannot change stock.

function batchProduct(array $attributes = []): Product
{
    return Product::create(array_merge([
        'name' => 'Produk Batch',
        'batch_number' => 'LAMA-1',
        'pbf_number' => 'PBF-BATCH',
        'stock' => 10,
        'unit_id' => unitId(),
        'type' => 'obat',
        'status' => 'active',
        'expire_date' => today()->addMonths(6)->toDateString(),
        'purchase_price' => 1000,
        'general_sell_price' => 2000,
    ], $attributes));
}

function addBatch(Product $product, string $number, ?string $expireDate, int $stock, float $price = 1000): ProductBatch
{
    $batch = $product->batches()->create([
        'batch_number' => $number,
        'expire_date' => $expireDate,
        'stock' => $stock,
        'purchase_price' => $price,
    ]);

    app(\App\Services\ProductStockService::class)->refresh($product);

    return $batch;
}

function sellBatchProduct(User $cashier, Product $product, int $quantity)
{
    return test()->actingAs($cashier)->post(route('cashier.store'), [
        'name' => 'Pelanggan',
        'customer_type_id' => CustomerType::where('name', 'Umum')->value('id'),
        'payment_type' => 'paid-off',
        'items' => [['id' => $product->id, 'quantity' => $quantity]],
    ]);
}

function productEditForm(Product $product, array $overrides = []): array
{
    return array_merge([
        'batch_number' => $product->batch_number,
        'pbf_number' => $product->pbf_number,
        'name' => $product->name,
        'unit_id' => $product->unit_id,
        'type' => $product->type,
        'expire_date' => $product->expire_date,
        'status' => $product->status,
        'purchase_price' => $product->purchase_price,
        'general_sell_price' => $product->general_sell_price,
    ], $overrides);
}

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => UserRole::ADMIN->value]);
    $this->cashier = User::factory()->create(['role' => UserRole::CASHIER->value]);
});

test('produk baru menyimpan stok awal di satu batch dan mencatatnya di riwayat stok', function () {
    $supplier = Supplier::create(['name' => 'PT Uji']);
    $group = ProductGroup::create(['name' => 'Grup Uji', 'category' => 'obat']);

    $this->actingAs($this->admin)
        ->post(route('products.store'), [
            'batch_number' => 'AWAL-1',
            'pbf_number' => 'PBF-AWAL',
            'name' => 'Produk Awal',
            'stock' => 25,
            'unit_id' => unitId(),
            'type' => 'obat',
            'expire_date' => today()->addYear()->toDateString(),
            'status' => 'active',
            'purchase_price' => 1500,
            'general_sell_price' => 2500,
            'supplier_id' => $supplier->id,
            'product_group_id' => $group->id,
        ])
        ->assertSessionHasNoErrors();

    $product = Product::where('name', 'Produk Awal')->sole();
    $batch = $product->batches()->sole();

    expect($product->stock)->toBe(25)
        ->and($batch->batch_number)->toBe('AWAL-1')
        ->and($batch->stock)->toBe(25)
        ->and((float) $batch->purchase_price)->toBe(1500.0)
        ->and($product->suppliers()->pluck('suppliers.id')->all())->toBe([$supplier->id]);

    $history = ProductStockHistory::sole();
    expect($history->transaction_type)->toBe(StockTransactionType::PRODUCT_CREATION->value)
        ->and($history->stock_before)->toBe(0)
        ->and($history->stock_after)->toBe(25)
        ->and($history->stock_change)->toBe(25);
});

test('penjualan memotong batch yang paling cepat kedaluwarsa lebih dulu', function () {
    $product = batchProduct(['stock' => 5, 'batch_number' => 'LAMBAT', 'expire_date' => today()->addMonths(6)->toDateString()]);
    $soon = addBatch($product, 'CEPAT', today()->addMonth()->toDateString(), 3, 1200);

    sellBatchProduct($this->cashier, $product, 4)->assertSessionHas('success');

    $late = $product->batches()->where('batch_number', 'LAMBAT')->sole();
    expect($soon->fresh()->stock)->toBe(0)
        ->and($late->stock)->toBe(4)
        ->and($product->fresh()->stock)->toBe(4);

    $used = TransactionItemBatch::orderBy('id')->get();
    expect($used->pluck('product_batch_id')->all())->toBe([$soon->id, $late->id])
        ->and($used->pluck('quantity')->all())->toBe([3, 1])
        ->and((float) $used->first()->purchase_price)->toBe(1200.0);
});

test('batch kedaluwarsa dipakai terakhir dan tanggal produk ikut batch yang terjual berikutnya', function () {
    $product = batchProduct(['stock' => 2, 'batch_number' => 'KEDALUWARSA', 'expire_date' => today()->subMonth()->toDateString()]);
    $fresh = addBatch($product, 'SEGAR', today()->addYear()->toDateString(), 3);

    // The expired batch still holds stock, but the fresh one is sold first.
    expect($product->fresh()->expire_date)->toBe($fresh->expire_date);

    sellBatchProduct($this->cashier, $product, 4)->assertSessionHas('success');

    $expired = $product->batches()->where('batch_number', 'KEDALUWARSA')->sole();
    expect($fresh->fresh()->stock)->toBe(0)
        ->and($expired->stock)->toBe(1)
        // Only the expired batch is left now, so the product shows its date.
        ->and($product->fresh()->expire_date)->toBe($expired->expire_date);
});

test('penjualan ditolak dan tidak mengubah apa pun jika stok batch kurang', function () {
    $product = batchProduct(['stock' => 5]);
    // Stock out of step with the batches (e.g. changed directly in the database).
    Product::whereKey($product->id)->update(['stock' => 50]);

    sellBatchProduct($this->cashier, $product, 20)->assertSessionHasErrors('items');

    expect($product->batches()->sole()->stock)->toBe(5)
        ->and(TransactionItemBatch::count())->toBe(0)
        ->and(ProductStockHistory::count())->toBe(0);
});

test('form edit produk tidak bisa mengubah stok', function () {
    $product = batchProduct(['stock' => 10]);

    $this->actingAs($this->admin)
        ->put(route('products.update', $product), productEditForm($product, ['stock' => 99, 'name' => 'Nama Baru']))
        ->assertSessionHasNoErrors();

    expect($product->fresh()->stock)->toBe(10)
        ->and($product->fresh()->name)->toBe('Nama Baru')
        ->and($product->batches()->sole()->stock)->toBe(10)
        ->and(ProductStockHistory::count())->toBe(0);
});

test('produk dengan satu batch: batch, kedaluwarsa, dan harga beli di form ikut ke batch itu', function () {
    $product = batchProduct();
    $expireDate = today()->addYears(2)->toDateString();

    $this->actingAs($this->admin)
        ->put(route('products.update', $product), productEditForm($product, [
            'batch_number' => 'KOREKSI-1',
            'expire_date' => $expireDate,
            'purchase_price' => 1300,
        ]))
        ->assertSessionHasNoErrors();

    $batch = $product->batches()->sole();
    expect($batch->batch_number)->toBe('KOREKSI-1')
        ->and($batch->expire_date)->toBe($expireDate)
        ->and((float) $batch->purchase_price)->toBe(1300.0);
});

test('produk dengan beberapa batch: batch, kedaluwarsa, dan harga beli di form diabaikan', function () {
    $product = batchProduct();
    addBatch($product, 'KEDUA', today()->addYear()->toDateString(), 4, 1100);
    $before = $product->fresh();

    $this->actingAs($this->admin)
        ->put(route('products.update', $product), productEditForm($before, [
            'batch_number' => 'DIABAIKAN',
            'expire_date' => today()->addYears(3)->toDateString(),
            'purchase_price' => 1,
            'name' => 'Nama Tetap Tersimpan',
        ]))
        ->assertSessionHasNoErrors();

    $product->refresh();
    expect($product->batch_number)->toBe($before->batch_number)
        ->and($product->expire_date)->toBe($before->expire_date)
        ->and((float) $product->purchase_price)->toBe((float) $before->purchase_price)
        ->and($product->name)->toBe('Nama Tetap Tersimpan')
        ->and($product->batches()->pluck('batch_number')->sort()->values()->all())->toBe(['KEDUA', 'LAMA-1']);
});

test('nomor batch yang tidak diubah lolos walau sama dengan produk lain atau lebih dari 20 karakter', function () {
    batchProduct(['name' => 'Produk Lain', 'batch_number' => 'SAMA-123', 'pbf_number' => 'PBF-LAIN']);
    $shared = batchProduct(['batch_number' => 'SAMA-123']);
    $long = batchProduct(['batch_number' => str_repeat('B', 30), 'pbf_number' => 'PBF-PANJANG']);

    foreach ([$shared, $long] as $product) {
        $this->actingAs($this->admin)
            ->put(route('products.update', $product), productEditForm($product, ['name' => 'Diubah']))
            ->assertSessionHasNoErrors();

        expect($product->fresh()->name)->toBe('Diubah');
    }
});

test('nomor batch yang diubah ke milik produk lain ditolak', function () {
    batchProduct(['name' => 'Produk Lain', 'batch_number' => 'MILIK-LAIN', 'pbf_number' => 'PBF-LAIN']);
    $product = batchProduct();

    $this->actingAs($this->admin)
        ->put(route('products.update', $product), productEditForm($product, ['batch_number' => 'MILIK-LAIN']))
        ->assertSessionHasErrors(['batch_number' => 'Batch number sudah digunakan']);
});

test('detail produk menampilkan batch berstok sesuai urutan FEFO, harga beli hanya untuk admin', function () {
    $product = batchProduct(['batch_number' => 'NANTI', 'expire_date' => today()->addYear()->toDateString()]);
    addBatch($product, 'DULU', today()->addMonth()->toDateString(), 2);
    addBatch($product, 'HABIS', today()->addWeek()->toDateString(), 0);

    $this->actingAs($this->admin)
        ->get(route('products.show', $product))
        ->assertInertia(fn ($page) => $page
            ->has('batches', 2)
            ->where('batches.0.batch_number', 'DULU')
            ->where('batches.1.batch_number', 'NANTI')
            ->has('batches.0.purchase_price'));

    $this->actingAs($this->cashier)
        ->get(route('products.show', $product))
        ->assertInertia(fn ($page) => $page
            ->has('batches', 2)
            ->missing('batches.0.purchase_price'));
});
