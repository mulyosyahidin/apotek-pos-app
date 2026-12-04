<?php

use App\Enums\StockEventStatus;
use App\Enums\StockEventType;
use App\Enums\UserRole;
use App\Models\Product;
use App\Models\StockEvent;
use App\Models\User;
use App\Services\StockOpnameService;

// The printable count sheet of a stock opname: batch, expiry and an empty
// box for the count, never the system stock (blind count).

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => UserRole::ADMIN->value]);
    $this->cashier = User::factory()->create(['role' => UserRole::CASHIER->value]);

    // Distinct numbers, so their absence from the sheet can be checked.
    $this->product = Product::create([
        'name' => 'Sirup Lembar',
        'batch_number' => 'LBR-PERTAMA',
        'stock' => 4371,
        'unit_id' => unitId(),
        'type' => 'obat',
        'status' => 'active',
        'expire_date' => today()->addMonths(5)->toDateString(),
        'purchase_price' => 98765,
        'general_sell_price' => 123456,
    ]);
    $this->product->batches()->create([
        'batch_number' => 'LBR-KEDUA',
        'expire_date' => today()->addYear()->toDateString(),
        'stock' => 5,
        'purchase_price' => 98765,
    ]);

    $this->opname = StockEvent::create([
        'number' => 'SO-20261203-007',
        'type' => StockEventType::STOCK_OPNAME->value,
        'status' => StockEventStatus::DRAFT->value,
        'draft_type' => StockEventType::STOCK_OPNAME->value,
        'user_id' => $this->cashier->id,
        'event_date' => today(),
        'note' => 'Rak depan',
    ]);
    app(StockOpnameService::class)->addProducts($this->opname, [$this->product->id]);
});

test('lembar hitung bisa dibuka kasir dan tidak memuat stok sistem atau harga', function () {
    $html = $this->actingAs($this->cashier)
        ->get(route('stock-opnames.sheet', $this->opname))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/html; charset=UTF-8')
        ->getContent();

    expect($html)->toContain('LEMBAR HITUNG STOK OPNAME')
        ->toContain('SO-20261203-007')
        ->toContain('Sirup Lembar')
        ->toContain('LBR-PERTAMA')
        ->toContain('LBR-KEDUA')
        ->toContain('Rak depan')
        ->toContain($this->cashier->name)
        ->not->toContain('4371')
        ->not->toContain('4.371')
        ->not->toContain('98765')
        ->not->toContain('98.765');
});

test('lembar hitung bisa dibatasi ke batch yang belum dihitung', function () {
    $counted = $this->opname->opnameItems()->where('batch_number', 'LBR-PERTAMA')->sole();
    app(StockOpnameService::class)->count($counted, 4371, $this->cashier);

    $html = $this->actingAs($this->admin)
        ->get(route('stock-opnames.sheet', ['stockEvent' => $this->opname, 'belum' => 1]))
        ->assertOk()
        ->getContent();

    expect($html)->toContain('Batch yang belum dihitung')
        ->toContain('LBR-KEDUA')
        ->not->toContain('LBR-PERTAMA');
});

test('lembar hitung bisa diunduh sebagai PDF', function () {
    $response = $this->actingAs($this->admin)
        ->get(route('stock-opnames.sheet.pdf', $this->opname))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'attachment; filename="lembar-hitung-SO-20261203-007.pdf"');

    expect($response->getContent())->toStartWith('%PDF');

    $this->actingAs($this->admin)
        ->get(route('stock-opnames.sheet.pdf', ['stockEvent' => $this->opname, 'belum' => 1]))
        ->assertHeader('Content-Disposition', 'attachment; filename="lembar-hitung-SO-20261203-007-belum-dihitung.pdf"');
});

test('lembar hitung hanya untuk stok opname', function () {
    $receipt = StockEvent::create([
        'number' => 'PB-20261203-001',
        'type' => StockEventType::RECEIPT->value,
        'status' => StockEventStatus::DRAFT->value,
        'draft_type' => StockEventType::RECEIPT->value,
        'user_id' => $this->admin->id,
        'event_date' => today(),
    ]);

    $this->actingAs($this->admin)->get(route('stock-opnames.sheet', $receipt))->assertNotFound();
});
