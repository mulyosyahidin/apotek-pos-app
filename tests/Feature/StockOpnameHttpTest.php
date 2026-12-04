<?php

use App\Enums\StockEventStatus;
use App\Enums\StockEventType;
use App\Enums\UserRole;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\StockEvent;
use App\Models\User;

// Stock opname pages: cashiers and admins count, cashiers count blind, and
// only an admin reviews and completes.

function httpOpnameProduct(array $attributes = []): Product
{
    return Product::create(array_merge([
        'name' => 'Produk Hitung',
        'batch_number' => 'H-1',
        'stock' => 10,
        'unit_id' => unitId(),
        'type' => 'obat',
        'status' => 'active',
        'expire_date' => today()->addMonths(6)->toDateString(),
        'purchase_price' => 1500,
        'general_sell_price' => 2500,
    ], $attributes));
}

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => UserRole::ADMIN->value]);
    $this->cashier = User::factory()->create(['role' => UserRole::CASHIER->value]);
});

function openOpname(User $user): StockEvent
{
    test()->actingAs($user)->post(route('stock-opnames.store'))->assertRedirect();

    return StockEvent::where('draft_type', StockEventType::STOCK_OPNAME->value)->sole();
}

test('kasir dan admin bisa membuka daftar dan memulai satu draft stok opname', function () {
    $this->actingAs($this->cashier)->get(route('stock-opnames.index'))->assertOk();

    $draft = openOpname($this->cashier);
    expect($draft->number)->toStartWith('SO-')
        ->and($draft->type)->toBe(StockEventType::STOCK_OPNAME->value);

    // The admin continues the same draft.
    $this->actingAs($this->admin)
        ->post(route('stock-opnames.store'))
        ->assertRedirect(route('stock-opnames.show', $draft));
    expect(StockEvent::count())->toBe(1);
});

test('kasir menghitung tanpa melihat stok sistem, selisih, atau harga', function () {
    $product = httpOpnameProduct();
    $draft = openOpname($this->cashier);

    $this->actingAs($this->cashier)
        ->post(route('stock-opnames.products.store', $draft), ['scope' => 'product', 'product_id' => $product->id])
        ->assertSessionHasNoErrors();

    $item = $draft->opnameItems()->sole();
    $this->actingAs($this->cashier)
        ->patch(route('stock-opnames.items.count', [$draft, $item]), ['counted_stock' => 7, 'note' => 'tiga hilang'])
        ->assertSessionHasNoErrors();

    $this->actingAs($this->cashier)
        ->get(route('stock-opnames.show', $draft))
        ->assertInertia(fn ($page) => $page
            ->component('StockOpnames/Show')
            ->where('isAdmin', false)
            ->where('summary', null)
            ->where('items.0.counted_stock', 7)
            ->where('items.0.note', 'tiga hilang')
            ->missing('items.0.system_stock')
            ->missing('items.0.current_stock')
            ->missing('items.0.difference')
            ->missing('items.0.purchase_price')
            ->missing('items.0.difference_value'));

    $this->actingAs($this->admin)
        ->get(route('stock-opnames.show', $draft))
        ->assertInertia(fn ($page) => $page
            ->where('isAdmin', true)
            ->where('items.0.system_stock', 10)
            ->where('items.0.difference', -3)
            ->where('summary.short_quantity', 3)
            ->where('summary.short_value', 4500));
});

test('hanya admin yang bisa mengisi sama dengan sistem, menyelesaikan, dan membatalkan', function () {
    $product = httpOpnameProduct();
    $draft = openOpname($this->cashier);
    $this->actingAs($this->cashier)->post(route('stock-opnames.products.store', $draft), ['scope' => 'all']);

    $this->actingAs($this->cashier)->post(route('stock-opnames.match-system', $draft))->assertForbidden();
    $this->actingAs($this->cashier)->post(route('stock-opnames.complete', $draft))->assertForbidden();
    $this->actingAs($this->cashier)->post(route('stock-opnames.cancel', $draft))->assertForbidden();

    $this->actingAs($this->admin)
        ->post(route('stock-opnames.complete', $draft))
        ->assertSessionHasErrors('event');

    $this->actingAs($this->admin)->post(route('stock-opnames.match-system', $draft))->assertSessionHasNoErrors();
    $this->actingAs($this->admin)
        ->post(route('stock-opnames.complete', $draft))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    expect($draft->fresh()->status)->toBe(StockEventStatus::COMPLETED->value)
        ->and($product->fresh()->stock)->toBe(10);

    // A completed opname cannot be counted any more.
    $this->actingAs($this->cashier)
        ->patch(route('stock-opnames.items.count', [$draft, $draft->opnameItems()->sole()]), ['counted_stock' => 1])
        ->assertSessionHasErrors('event');
});

test('admin menyelesaikan opname dan stok disesuaikan', function () {
    $product = httpOpnameProduct();
    $draft = openOpname($this->cashier);
    $this->actingAs($this->admin)->post(route('stock-opnames.products.store', $draft), ['scope' => 'product', 'product_id' => $product->id]);
    $this->actingAs($this->cashier)->patch(route('stock-opnames.items.count', [$draft, $draft->opnameItems()->sole()]), ['counted_stock' => 12]);

    $this->actingAs($this->admin)->post(route('stock-opnames.complete', $draft))->assertSessionHasNoErrors();

    expect($product->fresh()->stock)->toBe(12);
});

test('batch baru dari kasir memakai harga beli terakhir, kasir tidak boleh mengisi harga', function () {
    $product = httpOpnameProduct();
    $draft = openOpname($this->cashier);
    $line = [
        'product_id' => $product->id,
        'batch_number' => 'RAK-1',
        'expire_date' => today()->addYear()->toDateString(),
        'counted_stock' => 3,
    ];

    $this->actingAs($this->cashier)
        ->post(route('stock-opnames.new-batches.store', $draft), [...$line, 'purchase_price' => 1])
        ->assertSessionHasErrors('purchase_price');

    $this->actingAs($this->cashier)
        ->post(route('stock-opnames.new-batches.store', $draft), $line)
        ->assertSessionHasNoErrors();

    $item = $draft->opnameItems()->sole();
    expect($item->is_new_batch)->toBeTrue()
        ->and((float) $item->purchase_price)->toBe(1500.0)
        ->and($item->counted_stock)->toBe(3);

    // The admin sets the price for a new batch.
    $this->actingAs($this->admin)
        ->post(route('stock-opnames.new-batches.store', $draft), [...$line, 'batch_number' => 'RAK-2', 'purchase_price' => 1800])
        ->assertSessionHasNoErrors();
    expect((float) $draft->opnameItems()->where('batch_number', 'RAK-2')->value('purchase_price'))->toBe(1800.0);
});

test('hitungan divalidasi dan produk bisa dihapus dari daftar', function () {
    $product = httpOpnameProduct();
    $draft = openOpname($this->cashier);
    $this->actingAs($this->cashier)->post(route('stock-opnames.products.store', $draft), ['scope' => 'product', 'product_id' => $product->id]);
    $item = $draft->opnameItems()->sole();

    $this->actingAs($this->cashier)
        ->patch(route('stock-opnames.items.count', [$draft, $item]), ['counted_stock' => -1])
        ->assertSessionHasErrors('counted_stock');

    $this->actingAs($this->cashier)
        ->delete(route('stock-opnames.products.destroy', [$draft, $product]))
        ->assertSessionHasNoErrors();

    expect($draft->opnameItems()->count())->toBe(0);
});

test('penerimaan dan stok opname tidak bisa dibuka lewat halaman satu sama lain', function () {
    $opname = openOpname($this->admin);
    $receipt = StockEvent::create([
        'number' => StockEvent::nextNumber(StockEventType::RECEIPT),
        'type' => StockEventType::RECEIPT->value,
        'status' => StockEventStatus::DRAFT->value,
        'draft_type' => StockEventType::RECEIPT->value,
        'user_id' => $this->admin->id,
        'event_date' => today(),
    ]);

    $this->actingAs($this->admin)->get(route('stock-opnames.show', $receipt))->assertNotFound();
    $this->actingAs($this->admin)->get(route('stock-events.show', $opname))->assertNotFound();
    $this->actingAs($this->admin)->post(route('stock-events.complete', $opname))->assertNotFound();

    // The receipt list shows receipts only.
    $this->actingAs($this->admin)
        ->get(route('stock-events.index'))
        ->assertInertia(fn ($page) => $page->has('items', 1)->where('items.0.id', $receipt->id));
});

test('daftar stok opname menampilkan progres hitung', function () {
    $product = httpOpnameProduct();
    $draft = openOpname($this->cashier);
    $this->actingAs($this->cashier)->post(route('stock-opnames.products.store', $draft), ['scope' => 'product', 'product_id' => $product->id]);
    $batch = ProductBatch::create(['product_id' => $product->id, 'batch_number' => 'H-2', 'stock' => 4, 'purchase_price' => 1500]);
    $this->actingAs($this->cashier)->post(route('stock-opnames.products.store', $draft), ['scope' => 'product', 'product_id' => $product->id]);
    $this->actingAs($this->cashier)->patch(route('stock-opnames.items.count', [$draft, $draft->opnameItems()->where('product_batch_id', $batch->id)->sole()]), ['counted_stock' => 4]);

    $this->actingAs($this->cashier)
        ->get(route('stock-opnames.index'))
        ->assertInertia(fn ($page) => $page
            ->where('openStatus', 'draft')
            ->where('items.0.lines_count', 2)
            ->where('items.0.counted_count', 1));
});
