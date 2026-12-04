<?php

use App\Enums\UserRole;
use App\Models\CustomerType;
use App\Models\Product;
use App\Models\ProductStockHistory;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

// Bug #3 (docs/BUG.md): a sale must be saved atomically, with the stock checked
// against the total quantity per product and prices read from the database.

function cashierProduct(array $attributes = []): Product
{
    return Product::create(array_merge([
        'name' => 'Produk Uji',
        'stock' => 10,
        'unit_id' => unitId(),
        'type' => 'obat',
        'status' => 'active',
        'purchase_price' => 20000,
        'general_sell_price' => 38000,
    ], $attributes));
}

// "Umum" and "Medis" are created by the customer types migration.
function customerTypeId(string $name): int
{
    return CustomerType::where('name', $name)->value('id');
}

function saleRequest(array $items, string $customerType = 'Umum'): array
{
    return [
        'name' => 'Pelanggan Uji',
        'phone_number' => null,
        'customer_type_id' => customerTypeId($customerType),
        'payment_type' => 'paid-off',
        'items' => $items,
    ];
}

beforeEach(function () {
    $this->cashier = User::factory()->create(['role' => UserRole::CASHIER->value]);
});

test('penjualan valid menyimpan transaksi, item, stok, dan riwayat stok', function () {
    $product = cashierProduct(['stock' => 10]);

    $this->actingAs($this->cashier)
        ->from('/dashboard')
        ->post(route('cashier.store'), saleRequest([['id' => $product->id, 'quantity' => 4]]))
        ->assertRedirect('/dashboard')
        ->assertSessionHas('success');

    $transaction = Transaction::sole();
    expect($transaction->total_items)->toBe(4)
        ->and((float) $transaction->total_price)->toBe(152000.0)
        ->and($transaction->items)->toHaveCount(1)
        ->and((float) $transaction->items->first()->price)->toBe(38000.0)
        ->and($product->fresh()->stock)->toBe(6);

    $history = ProductStockHistory::sole();
    expect($history->stock_before)->toBe(10)
        ->and($history->stock_after)->toBe(6)
        ->and($history->action_id)->toBe($transaction->id);
});

test('pelanggan medis memakai harga jual medis', function () {
    $product = cashierProduct();
    $product->prices()->create([
        'customer_type_id' => customerTypeId('Medis'),
        'price' => 34400,
    ]);

    $this->actingAs($this->cashier)
        ->post(route('cashier.store'), saleRequest([['id' => $product->id, 'quantity' => 2]], 'Medis'))
        ->assertSessionHas('success');

    $transaction = Transaction::sole();
    expect((float) $transaction->total_price)->toBe(68800.0)
        ->and($transaction->customer_type_id)->toBe(customerTypeId('Medis'))
        ->and($transaction->customer_type_name)->toBe('Medis');
});

test('baris produk yang sama digabung sebelum cek stok', function () {
    $product = cashierProduct(['stock' => 5]);

    $this->actingAs($this->cashier)
        ->from('/dashboard')
        ->post(route('cashier.store'), saleRequest([
            ['id' => $product->id, 'quantity' => 3],
            ['id' => $product->id, 'quantity' => 3],
        ]))
        ->assertRedirect('/dashboard')
        ->assertSessionHasErrors(['items' => 'Stok produk Produk Uji tidak mencukupi. Stok saat ini: 5 Botol, dibutuhkan 6 Botol.']);

    expect(Transaction::count())->toBe(0)
        ->and(ProductStockHistory::count())->toBe(0)
        ->and($product->fresh()->stock)->toBe(5);
});

test('baris produk yang sama yang cukup stoknya disimpan sebagai satu item', function () {
    $product = cashierProduct(['stock' => 5]);

    $this->actingAs($this->cashier)
        ->post(route('cashier.store'), saleRequest([
            ['id' => $product->id, 'quantity' => 2],
            ['id' => $product->id, 'quantity' => 2],
        ]))
        ->assertSessionHas('success');

    $transaction = Transaction::sole();
    expect($transaction->total_items)->toBe(4)
        ->and($transaction->items)->toHaveCount(1)
        ->and($transaction->items->first()->quantity)->toBe(4)
        ->and($product->fresh()->stock)->toBe(1);
});

test('stok kurang pada salah satu produk membatalkan seluruh penjualan', function () {
    $enough = cashierProduct(['name' => 'Cukup', 'stock' => 10]);
    $short = cashierProduct(['name' => 'Kurang', 'stock' => 1]);

    $this->actingAs($this->cashier)
        ->post(route('cashier.store'), saleRequest([
            ['id' => $enough->id, 'quantity' => 2],
            ['id' => $short->id, 'quantity' => 5],
        ]))
        ->assertSessionHasErrors(['items' => 'Stok produk Kurang tidak mencukupi. Stok saat ini: 1 Botol, dibutuhkan 5 Botol.']);

    expect(Transaction::count())->toBe(0)
        ->and($enough->fresh()->stock)->toBe(10)
        ->and($short->fresh()->stock)->toBe(1);
});

test('error di tengah penyimpanan tidak meninggalkan data setengah jadi', function () {
    $first = cashierProduct(['name' => 'Pertama', 'stock' => 10]);
    $second = cashierProduct(['name' => 'Kedua', 'stock' => 10]);

    // Fail while saving the stock history of the second product, after the
    // transaction header, the first item and the first stock update are written.
    $saved = 0;
    ProductStockHistory::creating(function () use (&$saved) {
        if (++$saved === 2) {
            throw new RuntimeException('Simulasi kegagalan database');
        }
    });

    $this->withoutExceptionHandling();

    expect(fn () => $this->actingAs($this->cashier)->post(route('cashier.store'), saleRequest([
        ['id' => $first->id, 'quantity' => 3],
        ['id' => $second->id, 'quantity' => 3],
    ])))->toThrow(RuntimeException::class, 'Simulasi kegagalan database');

    expect(Transaction::count())->toBe(0)
        ->and(ProductStockHistory::count())->toBe(0)
        ->and($first->fresh()->stock)->toBe(10)
        ->and($second->fresh()->stock)->toBe(10);
});

test('produk yang sudah dihapus membatalkan penjualan tanpa error 500', function () {
    $active = cashierProduct(['name' => 'Aktif', 'stock' => 10]);
    $deleted = cashierProduct(['name' => 'Terhapus', 'stock' => 10]);
    $deleted->delete();

    $this->actingAs($this->cashier)
        ->from('/dashboard')
        ->post(route('cashier.store'), saleRequest([
            ['id' => $active->id, 'quantity' => 1],
            ['id' => $deleted->id, 'quantity' => 1],
        ]))
        ->assertRedirect('/dashboard')
        ->assertSessionHasErrors(['items' => 'Produk dengan ID '.$deleted->id.' tidak ditemukan atau sudah dihapus.']);

    expect(Transaction::count())->toBe(0)
        ->and($active->fresh()->stock)->toBe(10);
});

test('harga diambil dari database, bukan dari cache produk lama', function () {
    $product = cashierProduct(['general_sell_price' => 38000]);

    // The old code cached the product for a day under this key.
    $stale = $product->replicate()->forceFill(['id' => $product->id, 'general_sell_price' => 1000]);
    Cache::put('product-'.$product->id, $stale, now()->addDay());

    $this->actingAs($this->cashier)
        ->post(route('cashier.store'), saleRequest([['id' => $product->id, 'quantity' => 1]]))
        ->assertSessionHas('success');

    expect((float) Transaction::sole()->total_price)->toBe(38000.0);
});
