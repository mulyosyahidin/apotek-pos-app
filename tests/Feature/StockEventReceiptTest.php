<?php

use App\Enums\StockEventStatus;
use App\Enums\StockEventType;
use App\Enums\StockTransactionType;
use App\Enums\UserRole;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductStockHistory;
use App\Models\StockEvent;
use App\Models\Supplier;
use App\Models\User;

// Goods receipt (docs/stock-update-events-plan.md, stage 2): a draft only
// changes stock when it is completed; admin only.

function receiptProduct(array $attributes = []): Product
{
    return Product::create(array_merge([
        'name' => 'Produk Terima',
        'batch_number' => 'LAMA-1',
        'pbf_number' => 'PBF-TERIMA',
        'stock' => 7,
        'unit_id' => unitId(),
        'type' => 'obat',
        'status' => 'active',
        'expire_date' => '2027-03-13',
        'purchase_price' => 29859,
        'general_sell_price' => 38000,
    ], $attributes));
}

function receiptLine(Product $product, array $overrides = []): array
{
    return array_merge([
        'product_id' => $product->id,
        'batch_number' => 'BARU-1',
        'expire_date' => today()->addYear()->toDateString(),
        'quantity' => 20,
        'purchase_price' => 30500,
        'sell_price' => null,
    ], $overrides);
}

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => UserRole::ADMIN->value]);
    $this->travelTo(now()->setDate(2026, 12, 2)->setTime(9, 0));
});

function startReceipt(): StockEvent
{
    test()->actingAs(test()->admin)
        ->post(route('stock-events.store'), ['type' => StockEventType::RECEIPT->value])
        ->assertRedirect();

    return StockEvent::where('draft_type', StockEvent::draftKey(StockEventType::RECEIPT, test()->admin->id))->sole();
}

test('kasir bisa mencatat penerimaan, hanya admin yang menyelesaikan atau membatalkan', function () {
    $cashier = User::factory()->create(['role' => UserRole::CASHIER->value]);

    $this->actingAs($cashier)->get(route('stock-events.index'))->assertOk();
    $this->actingAs($cashier)->post(route('stock-events.store'), ['type' => 'receipt'])->assertRedirect();

    $draft = StockEvent::where('draft_type', StockEvent::draftKey(StockEventType::RECEIPT, $cashier->id))->sole();
    $this->actingAs($cashier)->post(route('stock-events.complete', $draft))->assertForbidden();
    $this->actingAs($cashier)->post(route('stock-events.cancel', $draft))->assertForbidden();
});

test('draft baru diberi nomor berurutan per hari dan hanya ada satu draft', function () {
    $draft = startReceipt();

    expect($draft->number)->toBe('PB-20261202-001')
        ->and($draft->status)->toBe(StockEventStatus::DRAFT->value)
        ->and($draft->user_id)->toBe($this->admin->id);

    // A second "create" opens the same draft.
    $this->actingAs($this->admin)
        ->post(route('stock-events.store'), ['type' => 'receipt'])
        ->assertRedirect(route('stock-events.show', $draft));
    expect(StockEvent::count())->toBe(1);

    $this->actingAs($this->admin)->post(route('stock-events.cancel', $draft));
    expect(startReceipt()->number)->toBe('PB-20261202-002');

    $this->travelTo(now()->addDay());
    expect(StockEvent::nextNumber(StockEventType::RECEIPT))->toBe('PB-20261203-001');
});

test('baris barang divalidasi dan baris ganda ditolak', function () {
    $draft = startReceipt();
    $product = receiptProduct();

    $this->actingAs($this->admin)
        ->post(route('stock-events.items.store', $draft), receiptLine($product, [
            'expire_date' => today()->toDateString(),
            'quantity' => 0,
            'purchase_price' => '',
        ]))
        ->assertSessionHasErrors(['expire_date', 'quantity', 'purchase_price']);

    $this->actingAs($this->admin)
        ->post(route('stock-events.items.store', $draft), receiptLine($product))
        ->assertSessionHasNoErrors();

    $this->actingAs($this->admin)
        ->post(route('stock-events.items.store', $draft), receiptLine($product, ['quantity' => 5]))
        ->assertSessionHasErrors('batch_number');

    expect($draft->items()->count())->toBe(1);
});

test('baris barang bisa diubah dan dihapus selama masih draft', function () {
    $draft = startReceipt();
    $product = receiptProduct();
    $this->actingAs($this->admin)->post(route('stock-events.items.store', $draft), receiptLine($product));
    $item = $draft->items()->sole();

    $this->actingAs($this->admin)
        ->patch(route('stock-events.items.update', [$draft, $item]), receiptLine($product, ['quantity' => 6, 'sell_price' => 40000]))
        ->assertSessionHasNoErrors();

    expect($item->fresh()->quantity)->toBe(6)
        ->and((float) $item->fresh()->sell_price)->toBe(40000.0);

    $this->actingAs($this->admin)
        ->delete(route('stock-events.items.destroy', [$draft, $item]))
        ->assertSessionHasNoErrors();

    expect($draft->items()->count())->toBe(0);
});

test('menyelesaikan penerimaan menambah stok ke batch lama dan batch baru', function () {
    $supplier = Supplier::create(['name' => 'PT Pemasok']);
    $product = receiptProduct();
    $oldBatch = $product->batches()->sole();
    $draft = startReceipt();

    $this->actingAs($this->admin)->patch(route('stock-events.update', $draft), [
        'supplier_id' => $supplier->id,
        'reference_number' => 'FK-001',
        'event_date' => '2026-12-01',
        'note' => "Baris satu\nbaris dua",
    ])->assertSessionHasNoErrors();

    // Top-up of the existing batch first, the new batch second: the product
    // must still show the new batch, whatever the order of the lines.
    $this->actingAs($this->admin)->post(route('stock-events.items.store', $draft), receiptLine($product, [
        'batch_number' => 'LAMA-1', 'expire_date' => '2027-03-13', 'quantity' => 6, 'purchase_price' => 29859,
    ]));
    $this->actingAs($this->admin)->post(route('stock-events.items.store', $draft), receiptLine($product, [
        'expire_date' => '2027-01-15', 'sell_price' => 40000,
    ]));

    // Nothing changes while it is a draft.
    expect($product->fresh()->stock)->toBe(7);

    $this->actingAs($this->admin)
        ->post(route('stock-events.complete', $draft))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    $product->refresh();
    $newBatch = ProductBatch::where('batch_number', 'BARU-1')->sole();

    expect($product->stock)->toBe(33)
        ->and($oldBatch->fresh()->stock)->toBe(13)
        ->and($newBatch->stock)->toBe(20)
        ->and((float) $newBatch->purchase_price)->toBe(30500.0)
        // The batch sold next (FEFO) gives the product's expiry.
        ->and($product->expire_date)->toBe('2027-01-15')
        ->and($product->batch_number)->toBe('BARU-1')
        ->and((float) $product->purchase_price)->toBe(30500.0)
        ->and((float) $product->general_sell_price)->toBe(40000.0);

    // Each line remembers the batch it went into.
    expect($draft->items()->orderBy('id')->pluck('product_batch_id')->all())->toBe([$oldBatch->id, $newBatch->id]);

    $history = ProductStockHistory::sole();
    expect($history->transaction_type)->toBe(StockTransactionType::STOCK_UPDATE->value)
        ->and($history->action_id)->toBe($draft->id)
        ->and($history->stock_before)->toBe(7)
        ->and($history->stock_after)->toBe(33)
        ->and($history->description)->toContain('PB-20261202-001')
        ->and($history->description)->toContain('FK-001');

    // The receipt's supplier is recorded for the product, with the receipt date.
    $recorded = $product->suppliers()->whereKey($supplier->id)->sole();
    expect($recorded->pivot->last_received_at)->toBe('2026-12-01');

    $draft->refresh();
    expect($draft->status)->toBe(StockEventStatus::COMPLETED->value)
        ->and($draft->draft_type)->toBeNull()
        ->and($draft->completed_at)->not->toBeNull();

    // A completed receipt cannot be changed, and a new draft can be started.
    $this->actingAs($this->admin)
        ->post(route('stock-events.items.store', $draft), receiptLine($product, ['batch_number' => 'LAIN']))
        ->assertSessionHasErrors('event');
    $this->actingAs($this->admin)
        ->post(route('stock-events.complete', $draft))
        ->assertSessionHasErrors('event');
    expect(startReceipt()->id)->not->toBe($draft->id);
});

test('di antara batch baru, harga beli tertinggi menjadi harga beli produk', function () {
    $product = receiptProduct();
    $draft = startReceipt();
    $this->actingAs($this->admin)->post(route('stock-events.items.store', $draft), receiptLine($product, ['batch_number' => 'MAHAL', 'purchase_price' => 31000]));
    $this->actingAs($this->admin)->post(route('stock-events.items.store', $draft), receiptLine($product, ['batch_number' => 'MURAH', 'purchase_price' => 30000]));

    $this->actingAs($this->admin)->post(route('stock-events.complete', $draft));

    expect($product->fresh()->batch_number)->toBe('MAHAL')
        ->and((float) $product->fresh()->purchase_price)->toBe(31000.0);
});

test('produk nonaktif bisa diterima', function () {
    $product = receiptProduct(['status' => 'inactive']);
    $draft = startReceipt();

    $this->actingAs($this->admin)
        ->post(route('stock-events.items.store', $draft), receiptLine($product))
        ->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('stock-events.complete', $draft));

    expect($product->fresh()->stock)->toBe(27)
        ->and($product->fresh()->status)->toBe('inactive');
});

test('penerimaan kosong atau yang membuat stok melebihi batas ditolak tanpa mengubah stok', function () {
    $product = receiptProduct();
    $draft = startReceipt();

    $this->actingAs($this->admin)
        ->post(route('stock-events.complete', $draft))
        ->assertSessionHasErrors('event');

    $this->actingAs($this->admin)->post(route('stock-events.items.store', $draft), receiptLine($product, ['quantity' => Product::MAX_STOCK]));
    $this->actingAs($this->admin)
        ->post(route('stock-events.complete', $draft))
        ->assertSessionHasErrors('event');

    expect($product->fresh()->stock)->toBe(7)
        ->and(ProductBatch::count())->toBe(1)
        ->and($draft->fresh()->status)->toBe(StockEventStatus::DRAFT->value);
});

test('membatalkan draft tidak mengubah stok', function () {
    $product = receiptProduct();
    $draft = startReceipt();
    $this->actingAs($this->admin)->post(route('stock-events.items.store', $draft), receiptLine($product));

    $this->actingAs($this->admin)
        ->post(route('stock-events.cancel', $draft))
        ->assertRedirect(route('stock-events.index'));

    expect($draft->fresh()->status)->toBe(StockEventStatus::CANCELLED->value)
        ->and($draft->fresh()->draft_type)->toBeNull()
        ->and($product->fresh()->stock)->toBe(7);
});

test('tanggal penerimaan tidak boleh di masa depan', function () {
    $draft = startReceipt();

    $this->actingAs($this->admin)
        ->patch(route('stock-events.update', $draft), ['event_date' => '2026-12-03'])
        ->assertSessionHasErrors('event_date');
});

test('daftar penerimaan bisa dicari dan difilter', function () {
    $supplier = Supplier::create(['name' => 'PT Kimia Sehat']);
    $product = receiptProduct(['name' => 'Amoxan Sirup']);
    $done = startReceipt();
    $this->actingAs($this->admin)->patch(route('stock-events.update', $done), ['supplier_id' => $supplier->id, 'reference_number' => 'FK-77', 'event_date' => '2026-12-01']);
    $this->actingAs($this->admin)->post(route('stock-events.items.store', $done), receiptLine($product, ['batch_number' => 'BX9']));
    $this->actingAs($this->admin)->post(route('stock-events.complete', $done));
    startReceipt();

    $count = fn (array $query) => count($this->actingAs($this->admin)
        ->get(route('stock-events.index', $query))
        ->viewData('page')['props']['items']);

    expect($count([]))->toBe(2)
        ->and($count(['search' => 'kimia']))->toBe(1)
        ->and($count(['search' => 'FK-77']))->toBe(1)
        ->and($count(['search' => 'amoxan']))->toBe(1)
        ->and($count(['search' => 'BX9']))->toBe(1)
        ->and($count(['search' => 'PB-20261202-002']))->toBe(1)
        ->and($count(['status' => 'draft']))->toBe(1)
        ->and($count(['status' => 'completed']))->toBe(1)
        ->and($count(['start_date' => '2026-12-02']))->toBe(1)
        ->and($count(['end_date' => '2026-12-01']))->toBe(1)
        ->and($count(['start_date' => 'bukan-tanggal', 'status' => 'ngawur']))->toBe(2);
});

test('pencarian produk: produk nonaktif dan harga beli hanya untuk admin', function () {
    receiptProduct(['name' => 'Beta Aktif']);
    receiptProduct(['name' => 'Beta Nonaktif', 'status' => 'inactive', 'pbf_number' => 'PBF-2']);
    $cashier = User::factory()->create(['role' => UserRole::CASHIER->value]);

    $search = fn (User $user, array $query) => $this->actingAs($user, 'sanctum')
        ->getJson(route('api.products.search', ['search' => 'Beta', ...$query]))
        ->json();

    $adminResult = $search($this->admin, ['include_inactive' => 1]);
    expect($adminResult)->toHaveCount(2)
        ->and($adminResult[0])->toHaveKey('purchase_price');

    $cashierResult = $search($cashier, ['include_inactive' => 1]);
    expect($cashierResult)->toHaveCount(1)
        ->and($cashierResult[0])->not->toHaveKey('purchase_price');

    expect($search($this->admin, []))->toHaveCount(1);
});
