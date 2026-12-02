<?php

use App\Enums\StockEventStatus;
use App\Enums\StockEventType;
use App\Enums\UserRole;
use App\Models\Product;
use App\Models\Product_stock_history;
use App\Models\StockEvent;
use App\Models\User;

// Goods receipt by a cashier: the cashier enters the goods without prices and
// submits; an admin fills in the purchase prices (prefilled with the latest
// ones) and approves, which adds the stock.

function approvalProduct(array $attributes = []): Product
{
    return Product::create(array_merge([
        'name' => 'Produk Persetujuan',
        'batch_number' => 'LAMA',
        'pbf_number' => 'PBF-SETUJU',
        'stock' => 7,
        'unit' => 'Botol',
        'type' => 'obat',
        'status' => 'active',
        'expire_date' => '2027-03-13',
        'purchase_price' => 29859,
        'general_sell_price' => 38000,
    ], $attributes));
}

function cashierLine(Product $product, array $overrides = []): array
{
    return array_merge([
        'product_id' => $product->id,
        'batch_number' => 'BARU',
        'expire_date' => today()->addYear()->toDateString(),
        'quantity' => 20,
    ], $overrides);
}

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => UserRole::ADMIN->value]);
    $this->cashier = User::factory()->create(['role' => UserRole::CASHIER->value, 'name' => 'Kasir Gudang']);
    $this->product = approvalProduct();

    $this->actingAs($this->cashier)->post(route('stock-events.store'), ['type' => 'receipt']);
    $this->receipt = StockEvent::where('draft_type', StockEvent::draftKey(StockEventType::RECEIPT, $this->cashier->id))->sole();
});

test('kasir mencatat barang tanpa harga dan tidak boleh mengirim harga', function () {
    $this->actingAs($this->cashier)
        ->post(route('stock-events.items.store', $this->receipt), cashierLine($this->product, ['purchase_price' => 1000]))
        ->assertSessionHasErrors(['purchase_price' => 'Harga beli diisi oleh admin saat menyetujui penerimaan']);

    $this->actingAs($this->cashier)
        ->post(route('stock-events.items.store', $this->receipt), cashierLine($this->product, ['sell_price' => 50000]))
        ->assertSessionHasErrors(['sell_price' => 'Harga jual diatur oleh admin']);

    $this->actingAs($this->cashier)
        ->post(route('stock-events.items.store', $this->receipt), cashierLine($this->product))
        ->assertSessionHasNoErrors();

    $item = $this->receipt->items()->sole();
    expect($item->purchase_price)->toBeNull()
        ->and($item->sell_price)->toBeNull()
        ->and($item->quantity)->toBe(20);
});

test('halaman penerimaan tidak mengirim harga apa pun ke kasir', function () {
    $this->actingAs($this->cashier)->post(route('stock-events.items.store', $this->receipt), cashierLine($this->product));

    $this->actingAs($this->cashier)
        ->get(route('stock-events.show', $this->receipt))
        ->assertInertia(fn ($page) => $page
            ->where('isAdmin', false)
            ->where('event.items.0.batch_number', 'BARU')
            ->missing('event.items.0.purchase_price')
            ->missing('event.items.0.sell_price')
            ->missing('event.items.0.last_purchase_price')
            ->missing('event.items.0.current_sell_price'));
});

test('kasir mengajukan penerimaan lalu tidak bisa mengubahnya lagi', function () {
    $this->actingAs($this->cashier)
        ->post(route('stock-events.submit', $this->receipt))
        ->assertSessionHasErrors(['event' => 'Tambahkan minimal satu barang sebelum mengajukan penerimaan.']);

    $this->actingAs($this->cashier)->post(route('stock-events.items.store', $this->receipt), cashierLine($this->product));
    $this->actingAs($this->cashier)
        ->post(route('stock-events.submit', $this->receipt))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    $receipt = $this->receipt->fresh();
    expect($receipt->status)->toBe(StockEventStatus::WAITING_APPROVAL->value)
        ->and($receipt->review_requested_by)->toBe($this->cashier->id)
        ->and($receipt->review_requested_at)->not->toBeNull()
        // Still the one open receipt, and nothing in stock has changed.
        ->and($receipt->draft_type)->toBe('receipt:'.$this->cashier->id)
        ->and($this->product->fresh()->stock)->toBe(7);

    $item = $receipt->items()->sole();
    $this->actingAs($this->cashier)
        ->post(route('stock-events.items.store', $receipt), cashierLine($this->product, ['batch_number' => 'LAIN']))
        ->assertSessionHasErrors('event');
    $this->actingAs($this->cashier)
        ->patch(route('stock-events.items.update', [$receipt, $item]), cashierLine($this->product, ['quantity' => 1]))
        ->assertSessionHasErrors('event');
    $this->actingAs($this->cashier)
        ->delete(route('stock-events.items.destroy', [$receipt, $item]))
        ->assertSessionHasErrors('event');
    $this->actingAs($this->cashier)
        ->patch(route('stock-events.update', $receipt), ['event_date' => today()->toDateString(), 'note' => 'x'])
        ->assertSessionHasErrors('event');
    $this->actingAs($this->cashier)
        ->post(route('stock-events.submit', $receipt))
        ->assertSessionHasErrors('event');

    // Opening "new receipt" leads back to the one waiting for approval.
    $this->actingAs($this->cashier)
        ->post(route('stock-events.store'), ['type' => 'receipt'])
        ->assertRedirect(route('stock-events.show', $receipt));

    expect($item->fresh()->quantity)->toBe(20);
});

test('admin melihat harga beli terakhir untuk mengisi persetujuan', function () {
    $this->actingAs($this->cashier)->post(route('stock-events.items.store', $this->receipt), cashierLine($this->product));
    $this->actingAs($this->cashier)->post(route('stock-events.submit', $this->receipt));

    $this->actingAs($this->admin)
        ->get(route('stock-events.show', $this->receipt))
        ->assertInertia(fn ($page) => $page
            ->where('isAdmin', true)
            ->where('event.status', 'waiting_approval')
            ->where('event.review_requester', 'Kasir Gudang')
            ->where('event.items.0.purchase_price', null)
            // Compared as numbers: decimals come back as strings or numbers depending on the database.
            ->where('event.items.0.last_purchase_price', fn ($price) => (float) $price === 29859.0)
            ->where('event.items.0.current_sell_price', fn ($price) => (float) $price === 38000.0));

    // The cashier's list knows their open receipt waits for approval; the
    // admin's list shows it among all receipts.
    $this->actingAs($this->cashier)
        ->get(route('stock-events.index'))
        ->assertInertia(fn ($page) => $page->where('drafts.receipt', 'waiting_approval'));
    $this->actingAs($this->admin)
        ->get(route('stock-events.index'))
        ->assertInertia(fn ($page) => $page
            ->where('items.0.id', $this->receipt->id)
            ->where('items.0.status', 'waiting_approval'));
});

test('admin menyetujui dengan harga beli, stok baru bertambah setelah disetujui', function () {
    $this->actingAs($this->cashier)->post(route('stock-events.items.store', $this->receipt), cashierLine($this->product));
    $this->actingAs($this->cashier)->post(route('stock-events.submit', $this->receipt));
    $item = $this->receipt->items()->sole();

    $this->actingAs($this->cashier)
        ->post(route('stock-events.complete', $this->receipt), ['purchase_prices' => [$item->id => 30500]])
        ->assertForbidden();

    $this->actingAs($this->admin)
        ->post(route('stock-events.complete', $this->receipt))
        ->assertSessionHasErrors(['event' => 'Harga beli 1 barang belum diisi.']);

    $this->actingAs($this->admin)
        ->post(route('stock-events.complete', $this->receipt), ['purchase_prices' => [$item->id => '']])
        ->assertSessionHasErrors("purchase_prices.{$item->id}");

    expect($this->product->fresh()->stock)->toBe(7)
        ->and(Product_stock_history::count())->toBe(0);

    $this->actingAs($this->admin)
        ->post(route('stock-events.complete', $this->receipt), [
            'purchase_prices' => [$item->id => 30500],
            'sell_prices' => [$item->id => 40000],
        ])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Penerimaan disetujui, stok sudah diperbarui');

    $receipt = $this->receipt->fresh();
    $product = $this->product->fresh();
    $item->refresh();

    expect($receipt->status)->toBe(StockEventStatus::COMPLETED->value)
        ->and($receipt->draft_type)->toBeNull()
        ->and($product->stock)->toBe(27)
        ->and((float) $product->purchase_price)->toBe(30500.0)
        ->and((float) $product->general_sell_price)->toBe(40000.0)
        ->and((float) $item->purchase_price)->toBe(30500.0)
        ->and((float) $item->sell_price)->toBe(40000.0)
        ->and($item->product_batch_id)->not->toBeNull()
        ->and(Product_stock_history::sole()->stock_after)->toBe(27);
});

test('harga jual kosong saat persetujuan tidak mengubah harga jual', function () {
    $this->actingAs($this->cashier)->post(route('stock-events.items.store', $this->receipt), cashierLine($this->product));
    $this->actingAs($this->cashier)->post(route('stock-events.submit', $this->receipt));
    $item = $this->receipt->items()->sole();

    $this->actingAs($this->admin)
        ->post(route('stock-events.complete', $this->receipt), [
            'purchase_prices' => [$item->id => 29859],
            'sell_prices' => [$item->id => ''],
        ])
        ->assertSessionHasNoErrors();

    expect((float) $this->product->fresh()->general_sell_price)->toBe(38000.0)
        ->and($item->fresh()->sell_price)->toBeNull();
});

test('admin bisa mengubah barang dan membatalkan penerimaan yang menunggu persetujuan', function () {
    $this->actingAs($this->cashier)->post(route('stock-events.items.store', $this->receipt), cashierLine($this->product));
    $this->actingAs($this->cashier)->post(route('stock-events.submit', $this->receipt));
    $item = $this->receipt->items()->sole();

    // The admin corrects the quantity (and must give the price while at it).
    $this->actingAs($this->admin)
        ->patch(route('stock-events.items.update', [$this->receipt, $item]), cashierLine($this->product, ['quantity' => 18, 'purchase_price' => 30000]))
        ->assertSessionHasNoErrors();
    expect($item->fresh()->quantity)->toBe(18);

    $this->actingAs($this->cashier)
        ->post(route('stock-events.cancel', $this->receipt))
        ->assertForbidden();

    $this->actingAs($this->admin)
        ->post(route('stock-events.cancel', $this->receipt))
        ->assertRedirect(route('stock-events.index'));

    expect($this->receipt->fresh()->status)->toBe(StockEventStatus::CANCELLED->value)
        ->and($this->receipt->fresh()->draft_type)->toBeNull()
        ->and($this->product->fresh()->stock)->toBe(7);
});

test('draft admin tetap bisa langsung diselesaikan dengan harga yang diisi', function () {
    // The admin has their own open receipt, next to the cashier's.
    $this->actingAs($this->admin)->post(route('stock-events.store'), ['type' => 'receipt']);
    $draft = StockEvent::where('draft_type', StockEvent::draftKey(StockEventType::RECEIPT, $this->admin->id))->sole();

    $this->actingAs($this->admin)
        ->post(route('stock-events.items.store', $draft), cashierLine($this->product))
        ->assertSessionHasErrors('purchase_price');

    $this->actingAs($this->admin)
        ->post(route('stock-events.items.store', $draft), cashierLine($this->product, ['purchase_price' => 31000]))
        ->assertSessionHasNoErrors();

    $this->actingAs($this->admin)
        ->post(route('stock-events.complete', $draft))
        ->assertSessionHasNoErrors();

    expect($draft->fresh()->status)->toBe(StockEventStatus::COMPLETED->value)
        ->and($this->product->fresh()->stock)->toBe(27)
        ->and((float) $this->product->fresh()->purchase_price)->toBe(31000.0);
});

test('daftar penerimaan bisa disaring status menunggu persetujuan', function () {
    $this->actingAs($this->cashier)->post(route('stock-events.items.store', $this->receipt), cashierLine($this->product));
    $this->actingAs($this->cashier)->post(route('stock-events.submit', $this->receipt));

    $this->actingAs($this->cashier)
        ->get(route('stock-events.index', ['status' => 'waiting_approval']))
        ->assertInertia(fn ($page) => $page
            ->has('items', 1)
            ->where('statuses.waiting_approval', 'Menunggu Persetujuan'));
});

test('kasir hanya melihat dan membuka penerimaan miliknya sendiri', function () {
    $other = User::factory()->create(['role' => UserRole::CASHIER->value, 'name' => 'Kasir Lain']);
    $this->actingAs($this->cashier)->post(route('stock-events.items.store', $this->receipt), cashierLine($this->product));
    $item = $this->receipt->items()->sole();

    // The other cashier's list does not show it.
    $this->actingAs($other)
        ->get(route('stock-events.index'))
        ->assertInertia(fn ($page) => $page->has('items', 0)->where('drafts', []));

    // Opening or changing it is "not found" for them.
    $this->actingAs($other)->get(route('stock-events.show', $this->receipt))->assertNotFound();
    $this->actingAs($other)
        ->patch(route('stock-events.update', $this->receipt), ['event_date' => today()->toDateString()])
        ->assertNotFound();
    $this->actingAs($other)
        ->post(route('stock-events.items.store', $this->receipt), cashierLine($this->product, ['batch_number' => 'X']))
        ->assertNotFound();
    $this->actingAs($other)
        ->patch(route('stock-events.items.update', [$this->receipt, $item]), cashierLine($this->product, ['quantity' => 1]))
        ->assertNotFound();
    $this->actingAs($other)->delete(route('stock-events.items.destroy', [$this->receipt, $item]))->assertNotFound();
    $this->actingAs($other)->post(route('stock-events.submit', $this->receipt))->assertNotFound();

    expect($item->fresh()->quantity)->toBe(20)
        ->and($this->receipt->fresh()->status)->toBe(StockEventStatus::DRAFT->value);

    // The owner still sees it, and the admin sees every receipt.
    $this->actingAs($this->cashier)
        ->get(route('stock-events.index'))
        ->assertInertia(fn ($page) => $page->has('items', 1)->where('drafts.receipt', 'draft'));
    $this->actingAs($this->admin)->get(route('stock-events.show', $this->receipt))->assertOk();
});

test('setiap kasir punya penerimaan terbukanya sendiri', function () {
    $other = User::factory()->create(['role' => UserRole::CASHIER->value]);

    $this->actingAs($other)->post(route('stock-events.store'), ['type' => 'receipt'])->assertRedirect();
    $otherReceipt = StockEvent::where('user_id', $other->id)->sole();

    expect($otherReceipt->id)->not->toBe($this->receipt->id)
        ->and($otherReceipt->draft_type)->toBe('receipt:'.$other->id);

    // Starting again leads each cashier back to their own open receipt.
    $this->actingAs($this->cashier)
        ->post(route('stock-events.store'), ['type' => 'receipt'])
        ->assertRedirect(route('stock-events.show', $this->receipt));
    $this->actingAs($other)
        ->post(route('stock-events.store'), ['type' => 'receipt'])
        ->assertRedirect(route('stock-events.show', $otherReceipt));

    $this->actingAs($this->admin)
        ->get(route('stock-events.index'))
        ->assertInertia(fn ($page) => $page->has('items', 2));
});
