<?php

use App\Enums\OpnameSalesBlock;
use App\Enums\StockEventStatus;
use App\Enums\StockEventType;
use App\Enums\UserRole;
use App\Models\CustomerType;
use App\Models\Product;
use App\Models\StockEvent;
use App\Models\Transaction;
use App\Models\User;
use App\Services\StockOpnameService;
use App\Services\StockOpnameSettings;

// While a stock opname draft is open, sales are held back according to the
// setting: none, the products being counted (default), or every sale.

function blockProduct(string $name): Product
{
    return Product::create([
        'name' => $name,
        'batch_number' => 'BLK-'.$name,
        'stock' => 10,
        'unit_id' => unitId(),
        'type' => 'obat',
        'status' => 'active',
        'purchase_price' => 1000,
        'general_sell_price' => 2000,
    ]);
}

function sellOne(User $cashier, Product $product)
{
    return test()->actingAs($cashier)->post(route('cashier.store'), [
        'name' => 'Pelanggan',
        'customer_type_id' => CustomerType::where('name', 'Umum')->value('id'),
        'payment_type' => 'paid-off',
        'items' => [['id' => $product->id, 'quantity' => 1]],
    ]);
}

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => UserRole::ADMIN->value]);
    $this->cashier = User::factory()->create(['role' => UserRole::CASHIER->value]);
    $this->counted = blockProduct('Dihitung');
    $this->other = blockProduct('Lainnya');

    $this->opname = StockEvent::create([
        'number' => 'SO-20261203-001',
        'type' => StockEventType::STOCK_OPNAME->value,
        'status' => StockEventStatus::DRAFT->value,
        'draft_type' => StockEventType::STOCK_OPNAME->value,
        'user_id' => $this->cashier->id,
        'event_date' => today(),
    ]);
    app(StockOpnameService::class)->addProducts($this->opname, [$this->counted->id]);
});

test('secara default produk dalam stok opname tidak bisa dijual, produk lain bisa', function () {
    expect(app(StockOpnameSettings::class)->salesBlock())->toBe(OpnameSalesBlock::PRODUCTS);

    sellOne($this->cashier, $this->counted)
        ->assertSessionHasErrors(['items' => 'Produk Dihitung sedang dihitung di stok opname SO-20261203-001 dan belum bisa dijual sampai stok opname selesai.']);
    expect($this->counted->fresh()->stock)->toBe(10);

    sellOne($this->cashier, $this->other)->assertSessionHas('success');
    expect(Transaction::count())->toBe(1);
});

test('cek ketersediaan di kasir menolak produk yang sedang dihitung', function () {
    $check = fn (Product $product) => $this->actingAs($this->cashier, 'sanctum')
        ->getJson(route('api.products.availability', ['product' => $product->id, 'quantity' => 1]))
        ->json();

    expect($check($this->counted))->toMatchArray(['available' => false, 'reason' => 'stock_opname'])
        ->and($check($this->other)['available'])->toBeTrue();
});

test('mode tidak memblokir membiarkan semua penjualan', function () {
    app(StockOpnameSettings::class)->saveSalesBlock(OpnameSalesBlock::NONE);

    sellOne($this->cashier, $this->counted)->assertSessionHas('success');

    $this->actingAs($this->cashier)
        ->get(route('pos'))
        ->assertInertia(fn ($page) => $page->where('stockOpnameBlock', null));
});

test('mode blokir semua menahan setiap penjualan', function () {
    app(StockOpnameSettings::class)->saveSalesBlock(OpnameSalesBlock::ALL);

    sellOne($this->cashier, $this->other)->assertSessionHasErrors('items');
    expect(Transaction::count())->toBe(0);

    $this->actingAs($this->cashier)
        ->get(route('pos'))
        ->assertInertia(fn ($page) => $page
            ->where('stockOpnameBlock.mode', 'all')
            ->where('stockOpnameBlock.number', 'SO-20261203-001'));
});

test('setelah stok opname selesai atau dibatalkan penjualan kembali normal', function () {
    app(StockOpnameService::class)->matchSystem($this->opname, $this->admin);
    app(StockOpnameService::class)->complete($this->opname, $this->admin);

    sellOne($this->cashier, $this->counted)->assertSessionHas('success');

    $this->actingAs($this->cashier)
        ->get(route('pos'))
        ->assertInertia(fn ($page) => $page->where('stockOpnameBlock', null));
});

test('halaman kasir menampilkan pemberitahuan stok opname yang memblokir', function () {
    $this->actingAs($this->cashier)
        ->get(route('pos'))
        ->assertInertia(fn ($page) => $page
            ->where('stockOpnameBlock.mode', 'products')
            ->where('stockOpnameBlock.number', 'SO-20261203-001'));

    $this->actingAs($this->cashier)
        ->get(route('stock-opnames.show', $this->opname))
        ->assertInertia(fn ($page) => $page->where('salesBlock.mode', 'products'));
});

test('hanya admin yang bisa mengubah pengaturan stok opname', function () {
    $this->actingAs($this->cashier)->get(route('settings.stock-opname.edit'))->assertForbidden();
    $this->actingAs($this->cashier)->put(route('settings.stock-opname.update'), ['sales_block' => 'none'])->assertForbidden();

    $this->actingAs($this->admin)
        ->get(route('settings.stock-opname.edit'))
        ->assertInertia(fn ($page) => $page->where('salesBlock', 'products')->has('options', 3));

    $this->actingAs($this->admin)
        ->put(route('settings.stock-opname.update'), ['sales_block' => 'salah'])
        ->assertSessionHasErrors('sales_block');

    $this->actingAs($this->admin)
        ->put(route('settings.stock-opname.update'), ['sales_block' => 'all'])
        ->assertRedirect(route('settings.stock-opname.edit'));

    expect(app(StockOpnameSettings::class)->salesBlock())->toBe(OpnameSalesBlock::ALL);
});
