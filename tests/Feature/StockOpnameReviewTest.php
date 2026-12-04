<?php

use App\Enums\StockEventStatus;
use App\Enums\UserRole;
use App\Models\CustomerType;
use App\Models\Product;
use App\Models\StockEvent;
use App\Models\User;

// A counter hands the counted stock opname to an admin ("minta review");
// it is then locked for counters until an admin completes it, cancels it,
// or sends it back for recounting.

function reviewProduct(string $name = 'Produk Review'): Product
{
    return Product::create([
        'name' => $name,
        'batch_number' => 'RV-'.$name,
        'stock' => 10,
        'unit_id' => unitId(),
        'type' => 'obat',
        'status' => 'active',
        'purchase_price' => 1000,
        'general_sell_price' => 2000,
    ]);
}

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => UserRole::ADMIN->value]);
    $this->cashier = User::factory()->create(['role' => UserRole::CASHIER->value]);
    $this->product = reviewProduct();

    $this->actingAs($this->cashier)->post(route('stock-opnames.store'));
    $this->opname = StockEvent::where('draft_type', 'stock-opname')->sole();
    $this->actingAs($this->cashier)->post(route('stock-opnames.products.store', $this->opname), [
        'scope' => 'product',
        'product_id' => $this->product->id,
    ]);
    $this->line = $this->opname->opnameItems()->sole();
});

function countLine(User $user, StockEvent $opname, $line, int $counted)
{
    return test()->actingAs($user)->patch(route('stock-opnames.items.count', [$opname, $line]), ['counted_stock' => $counted]);
}

test('kasir baru bisa minta review setelah semua batch dihitung', function () {
    $this->actingAs($this->cashier)
        ->post(route('stock-opnames.request-review', $this->opname))
        ->assertSessionHasErrors(['event' => '1 batch belum dihitung. Hitung semua batch sebelum meminta review.']);

    countLine($this->cashier, $this->opname, $this->line, 8)->assertSessionHasNoErrors();

    $this->actingAs($this->cashier)
        ->post(route('stock-opnames.request-review', $this->opname))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    $opname = $this->opname->fresh();
    expect($opname->status)->toBe(StockEventStatus::IN_REVIEW->value)
        ->and($opname->review_requested_by)->toBe($this->cashier->id)
        ->and($opname->review_requested_at)->not->toBeNull()
        // Still the one open opname: no new draft, sales stay held back.
        ->and($opname->draft_type)->toBe('stock-opname');

    $this->actingAs($this->admin)
        ->get(route('stock-opnames.show', $this->opname))
        ->assertInertia(fn ($page) => $page
            ->where('event.status', 'in_review')
            ->where('event.review_requester', $this->cashier->name));
});

test('selama review kasir tidak bisa mengubah apa pun, admin masih bisa', function () {
    countLine($this->cashier, $this->opname, $this->line, 8);
    $this->actingAs($this->cashier)->post(route('stock-opnames.request-review', $this->opname));

    countLine($this->cashier, $this->opname, $this->line, 9)->assertSessionHasErrors('event');
    $this->actingAs($this->cashier)
        ->post(route('stock-opnames.products.store', $this->opname), ['scope' => 'product', 'product_id' => reviewProduct('Lain')->id])
        ->assertSessionHasErrors('event');
    $this->actingAs($this->cashier)
        ->post(route('stock-opnames.new-batches.store', $this->opname), [
            'product_id' => $this->product->id, 'batch_number' => 'BARU', 'counted_stock' => 1,
        ])
        ->assertSessionHasErrors('event');
    $this->actingAs($this->cashier)
        ->patch(route('stock-opnames.update', $this->opname), ['event_date' => today()->toDateString(), 'note' => 'x'])
        ->assertSessionHasErrors('event');
    $this->actingAs($this->cashier)
        ->delete(route('stock-opnames.products.destroy', [$this->opname, $this->product]))
        ->assertSessionHasErrors('event');

    expect($this->line->fresh()->counted_stock)->toBe(8);

    // The admin can still correct a count while reviewing.
    countLine($this->admin, $this->opname, $this->line, 9)->assertSessionHasNoErrors();
    expect($this->line->fresh()->counted_stock)->toBe(9);
});

test('admin mengembalikan ke kasir dengan catatan, kasir bisa menghitung ulang', function () {
    countLine($this->cashier, $this->opname, $this->line, 8);
    $this->actingAs($this->cashier)->post(route('stock-opnames.request-review', $this->opname));

    $this->actingAs($this->cashier)
        ->post(route('stock-opnames.return', $this->opname), ['review_note' => 'x'])
        ->assertForbidden();

    $this->actingAs($this->admin)
        ->post(route('stock-opnames.return', $this->opname), ['review_note' => 'Hitung ulang rak B'])
        ->assertSessionHasNoErrors();

    $opname = $this->opname->fresh();
    expect($opname->status)->toBe(StockEventStatus::DRAFT->value)
        ->and($opname->review_note)->toBe('Hitung ulang rak B')
        ->and($opname->review_requested_at)->toBeNull();

    $this->actingAs($this->cashier)
        ->get(route('stock-opnames.show', $this->opname))
        ->assertInertia(fn ($page) => $page->where('event.review_note', 'Hitung ulang rak B'));

    countLine($this->cashier, $this->opname, $this->line, 10)->assertSessionHasNoErrors();

    // Asking again clears the admin's note.
    $this->actingAs($this->cashier)->post(route('stock-opnames.request-review', $this->opname));
    expect($this->opname->fresh()->review_note)->toBeNull();

    // Only an opname in review can be sent back.
    $this->actingAs($this->admin)->post(route('stock-opnames.return', $this->opname));
    $this->actingAs($this->admin)
        ->post(route('stock-opnames.return', $this->opname))
        ->assertSessionHasErrors('event');
});

test('admin bisa menyelesaikan atau membatalkan stok opname yang menunggu review', function () {
    countLine($this->cashier, $this->opname, $this->line, 7);
    $this->actingAs($this->cashier)->post(route('stock-opnames.request-review', $this->opname));

    $this->actingAs($this->admin)
        ->post(route('stock-opnames.complete', $this->opname))
        ->assertSessionHasNoErrors();

    expect($this->opname->fresh()->status)->toBe(StockEventStatus::COMPLETED->value)
        ->and($this->product->fresh()->stock)->toBe(7);

    // A second opname, cancelled while in review.
    $this->actingAs($this->cashier)->post(route('stock-opnames.store'));
    $second = StockEvent::where('draft_type', 'stock-opname')->sole();
    $this->actingAs($this->cashier)->post(route('stock-opnames.products.store', $second), ['scope' => 'product', 'product_id' => $this->product->id]);
    countLine($this->cashier, $second, $second->opnameItems()->sole(), 7);
    $this->actingAs($this->cashier)->post(route('stock-opnames.request-review', $second));

    $this->actingAs($this->admin)
        ->post(route('stock-opnames.cancel', $second))
        ->assertRedirect(route('stock-opnames.index'));

    expect($second->fresh()->status)->toBe(StockEventStatus::CANCELLED->value)
        ->and($second->fresh()->draft_type)->toBeNull();
});

test('penjualan tetap ditahan selama menunggu review', function () {
    countLine($this->cashier, $this->opname, $this->line, 8);
    $this->actingAs($this->cashier)->post(route('stock-opnames.request-review', $this->opname));

    $this->actingAs($this->cashier)
        ->post(route('cashier.store'), [
            'name' => 'Pelanggan',
            'customer_type_id' => CustomerType::where('name', 'Umum')->value('id'),
            'payment_type' => 'paid-off',
            'items' => [['id' => $this->product->id, 'quantity' => 1]],
        ])
        ->assertSessionHasErrors('items');
});

test('daftar bisa disaring status menunggu review, penerimaan tidak memakai status itu', function () {
    countLine($this->cashier, $this->opname, $this->line, 8);
    $this->actingAs($this->cashier)->post(route('stock-opnames.request-review', $this->opname));

    $this->actingAs($this->admin)
        ->get(route('stock-opnames.index', ['status' => 'in_review']))
        ->assertInertia(fn ($page) => $page
            ->has('items', 1)
            ->where('statuses.in_review', 'Menunggu Review'));

    $this->actingAs($this->admin)
        ->get(route('stock-events.index'))
        ->assertInertia(fn ($page) => $page->missing('statuses.in_review'));
});
