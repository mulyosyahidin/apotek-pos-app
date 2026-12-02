<?php

use App\Enums\StockEventStatus;
use App\Enums\StockEventType;
use App\Enums\StockTransactionType;
use App\Enums\UserRole;
use App\Models\Product;
use App\Models\Product_stock_history;
use App\Models\ProductBatch;
use App\Models\StockEvent;
use App\Models\StockOpnameItem;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ProductStockService;
use App\Services\StockOpnameService;
use Illuminate\Validation\ValidationException;

// Stock opname (docs/stock-update-events-plan.md): counted per batch; the
// difference between the count and the stock at counting time is applied on
// completion, so sales made meanwhile are kept.

function opnameProduct(array $attributes = []): Product
{
    return Product::create(array_merge([
        'name' => 'Produk Opname',
        'batch_number' => 'A',
        'stock' => 10,
        'unit' => 'Botol',
        'type' => 'obat',
        'status' => 'active',
        'expire_date' => today()->addMonths(3)->toDateString(),
        'purchase_price' => 1000,
        'general_sell_price' => 2000,
    ], $attributes));
}

function opnameBatch(Product $product, string $number, int $stock, ?string $expireDate = null, float $price = 1000): ProductBatch
{
    $batch = $product->batches()->create([
        'batch_number' => $number,
        'expire_date' => $expireDate ?? today()->addYear()->toDateString(),
        'stock' => $stock,
        'purchase_price' => $price,
    ]);

    app(ProductStockService::class)->refresh($product);

    return $batch;
}

function startOpname(User $user): StockEvent
{
    return StockEvent::create([
        'number' => StockEvent::nextNumber(StockEventType::STOCK_OPNAME),
        'type' => StockEventType::STOCK_OPNAME->value,
        'status' => StockEventStatus::DRAFT->value,
        'draft_type' => StockEventType::STOCK_OPNAME->value,
        'user_id' => $user->id,
        'event_date' => today(),
    ]);
}

function opnameLine(StockEvent $event, ProductBatch $batch): StockOpnameItem
{
    return $event->opnameItems()->where('product_batch_id', $batch->id)->sole();
}

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => UserRole::ADMIN->value]);
    $this->cashier = User::factory()->create(['role' => UserRole::CASHIER->value]);
    $this->service = app(StockOpnameService::class);
});

test('menambah produk membuat baris untuk setiap batch berstok, tanpa duplikat', function () {
    $product = opnameProduct();
    $second = opnameBatch($product, 'B', 5);
    opnameBatch($product, 'KOSONG', 0);
    $empty = opnameProduct(['name' => 'Tanpa Stok', 'batch_number' => 'X1', 'stock' => 0]);
    $newest = opnameBatch($empty, 'X2', 0);
    $event = startOpname($this->admin);

    expect($this->service->addProducts($event, [$product->id, $empty->id]))->toBe(3);

    $lines = $event->opnameItems()->get();
    expect($lines->where('product_id', $product->id)->pluck('batch_number')->sort()->values()->all())->toBe(['A', 'B'])
        // A product without stock gets its newest batch, so shelf stock can be counted.
        ->and($lines->where('product_id', $empty->id)->sole()->product_batch_id)->toBe($newest->id)
        ->and($lines->whereNotNull('counted_stock'))->toHaveCount(0);

    // Adding again skips batches already in the opname.
    expect($this->service->addProducts($event, [$product->id]))->toBe(0)
        ->and(opnameLine($event, $second)->batch_number)->toBe('B');
});

test('cakupan per supplier dan semua produk aktif hanya memakai produk aktif', function () {
    $supplier = Supplier::create(['name' => 'PT Opname']);
    $main = opnameProduct(['name' => 'Utama', 'supplier_id' => $supplier->id]);
    $received = opnameProduct(['name' => 'Dari Penerimaan']);
    $received->suppliers()->attach($supplier->id, ['last_received_at' => today()]);
    opnameProduct(['name' => 'Nonaktif', 'supplier_id' => $supplier->id, 'status' => 'inactive']);
    $other = opnameProduct(['name' => 'Supplier Lain']);

    $bySupplier = startOpname($this->admin);
    $this->service->addSupplier($bySupplier, $supplier);
    expect($bySupplier->opnameItems()->pluck('product_id')->sort()->values()->all())->toBe([$main->id, $received->id]);

    $bySupplier->update(['status' => StockEventStatus::CANCELLED->value, 'draft_type' => null]);
    $all = startOpname($this->admin);
    $this->service->addAllActive($all);
    expect($all->opnameItems()->pluck('product_id')->sort()->values()->all())->toBe([$main->id, $received->id, $other->id]);
});

test('menyelesaikan opname menerapkan selisih per batch dan mencatat riwayat stok', function () {
    $product = opnameProduct();
    $first = $product->batches()->sole();
    $second = opnameBatch($product, 'B', 5);
    $event = startOpname($this->admin);
    $this->service->addProducts($event, [$product->id]);

    $this->service->count(opnameLine($event, $first), 8, $this->cashier, 'dua botol pecah');
    $this->service->count(opnameLine($event, $second), 4, $this->cashier);

    $line = opnameLine($event, $first);
    expect($line->system_stock)->toBe(10)
        ->and($line->difference())->toBe(-2)
        ->and($line->counted_by)->toBe($this->cashier->id)
        ->and($line->note)->toBe('dua botol pecah');

    $this->service->complete($event, $this->admin);

    expect($first->fresh()->stock)->toBe(8)
        ->and($second->fresh()->stock)->toBe(4)
        ->and($product->fresh()->stock)->toBe(12);

    $history = Product_stock_history::sole();
    expect($history->transaction_type)->toBe(StockTransactionType::STOCK_UPDATE->value)
        ->and($history->action_id)->toBe($event->id)
        ->and($history->stock_before)->toBe(15)
        ->and($history->stock_after)->toBe(12)
        ->and($history->stock_change)->toBe(-3)
        ->and($history->description)->toContain($event->number);

    $event->refresh();
    expect($event->status)->toBe(StockEventStatus::COMPLETED->value)
        ->and($event->draft_type)->toBeNull();
});

test('penjualan di antara menghitung dan menyelesaikan tidak tertimpa', function () {
    $product = opnameProduct(['stock' => 10]);
    $batch = $product->batches()->sole();
    $event = startOpname($this->admin);
    $this->service->addProducts($event, [$product->id]);

    // Counted 8 while the system said 10, then 3 were sold.
    $this->service->count(opnameLine($event, $batch), 8, $this->cashier);
    app(ProductStockService::class)->deduct($product, 3);

    $this->service->complete($event, $this->admin);

    // 7 left in the system + (8 - 10) = 5 on the shelf.
    expect($batch->fresh()->stock)->toBe(5)
        ->and($product->fresh()->stock)->toBe(5);
});

test('stok batch tidak pernah menjadi negatif', function () {
    $product = opnameProduct(['stock' => 5]);
    $batch = $product->batches()->sole();
    $event = startOpname($this->admin);
    $this->service->addProducts($event, [$product->id]);

    $this->service->count(opnameLine($event, $batch), 0, $this->cashier);
    app(ProductStockService::class)->deduct($product, 5);
    $this->service->complete($event, $this->admin);

    expect($batch->fresh()->stock)->toBe(0);
});

test('batch baru yang ditemukan di rak dibuat saat opname selesai', function () {
    $product = opnameProduct(['stock' => 2]);
    $event = startOpname($this->admin);
    $this->service->addProducts($event, [$product->id]);
    $this->service->count($event->opnameItems()->sole(), 2, $this->cashier);

    $line = $this->service->addNewBatch($event, $product, 'RAK-9', today()->addMonths(8)->toDateString(), 1250, 4, $this->cashier);

    expect(fn () => $this->service->addNewBatch($event, $product, 'RAK-9', $line->expire_date, 1250, 1, $this->cashier))
        ->toThrow(ValidationException::class);
    expect(fn () => $this->service->addNewBatch($event, $product, 'A', $product->batches()->first()->expire_date, 1000, 1, $this->cashier))
        ->toThrow(ValidationException::class);

    $this->service->complete($event, $this->admin);

    $batch = ProductBatch::where('batch_number', 'RAK-9')->sole();
    expect($batch->stock)->toBe(4)
        ->and((float) $batch->purchase_price)->toBe(1250.0)
        ->and($line->fresh()->product_batch_id)->toBe($batch->id)
        ->and($product->fresh()->stock)->toBe(6);
});

test('opname tidak bisa diselesaikan selama ada batch yang belum dihitung', function () {
    $product = opnameProduct();
    opnameBatch($product, 'B', 5);
    $event = startOpname($this->admin);

    expect(fn () => $this->service->complete($event, $this->admin))->toThrow(ValidationException::class);

    $this->service->addProducts($event, [$product->id]);
    $this->service->count($event->opnameItems()->first(), 10, $this->cashier);

    expect(fn () => $this->service->complete($event, $this->admin))->toThrow(ValidationException::class, '1 batch belum dihitung');

    // "Sama dengan sistem" fills the rest with no difference.
    expect($this->service->matchSystem($event, $this->admin))->toBe(1);
    $this->service->complete($event, $this->admin);

    expect($product->fresh()->stock)->toBe(15)
        ->and(Product_stock_history::count())->toBe(0);
});

test('ringkasan menghitung selisih lebih, kurang, dan nilainya', function () {
    $product = opnameProduct();
    $first = $product->batches()->sole();
    $second = opnameBatch($product, 'B', 5, null, 2000);
    $third = opnameBatch($product, 'C', 4);
    $event = startOpname($this->admin);
    $this->service->addProducts($event, [$product->id]);

    $this->service->count(opnameLine($event, $first), 12, $this->cashier);
    $this->service->count(opnameLine($event, $second), 3, $this->cashier);

    expect($this->service->summary($event))->toMatchArray([
        'lines' => 3,
        'counted' => 2,
        'uncounted' => 1,
        'matched' => 0,
        'over' => 1,
        'short' => 1,
        'over_quantity' => 2,
        'short_quantity' => 2,
        'over_value' => 2000.0,
        'short_value' => 4000.0,
    ]);

    $this->service->count(opnameLine($event, $third), 4, $this->cashier);
    expect($this->service->summary($event)['matched'])->toBe(1);
});

test('produk bisa dihapus dari opname, batch lama tidak bisa dihapus sendiri', function () {
    $product = opnameProduct();
    $other = opnameProduct(['name' => 'Lain']);
    $event = startOpname($this->admin);
    $this->service->addProducts($event, [$product->id, $other->id]);

    expect(fn () => $this->service->removeNewBatch($event->opnameItems()->first()))->toThrow(ValidationException::class);

    $new = $this->service->addNewBatch($event, $product, 'BARU', null, 1000, 1, $this->cashier);
    $this->service->removeNewBatch($new);
    $this->service->removeProduct($event, $other->id);

    expect($event->opnameItems()->pluck('product_id')->unique()->values()->all())->toBe([$product->id])
        ->and($event->opnameItems()->where('is_new_batch', true)->count())->toBe(0);
});

test('opname yang sudah selesai atau event lain tidak bisa diubah', function () {
    $product = opnameProduct();
    $event = startOpname($this->admin);
    $this->service->addProducts($event, [$product->id]);
    $this->service->matchSystem($event, $this->admin);
    $this->service->complete($event, $this->admin);

    expect(fn () => $this->service->addProducts($event, [$product->id]))->toThrow(ValidationException::class)
        ->and(fn () => $this->service->complete($event, $this->admin))->toThrow(ValidationException::class);

    $receipt = StockEvent::create([
        'number' => StockEvent::nextNumber(StockEventType::RECEIPT),
        'type' => StockEventType::RECEIPT->value,
        'status' => StockEventStatus::DRAFT->value,
        'draft_type' => StockEventType::RECEIPT->value,
        'user_id' => $this->admin->id,
        'event_date' => today(),
    ]);
    expect(fn () => $this->service->addProducts($receipt, [$product->id]))->toThrow(ValidationException::class, 'bukan stok opname');
});
