<?php

use App\Enums\UserRole;
use App\Models\CustomerType;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

// Every sale needs a customer type; "Umum" is created by the customer types migration.
function reportCustomerType(): array
{
    $customerType = CustomerType::default();

    return [
        'customer_type_id' => $customerType->id,
        'customer_type_name' => $customerType->name,
    ];
}

test('laporan menampilkan penjualan hari ini secara default dan semua waktu saat dipilih', function () {
    $this->withoutVite();
    $this->freezeTime();
    $admin = User::factory()->create(['role' => UserRole::ADMIN->value]);

    $today = Transaction::create([
        'user_id' => $admin->id,
        ...reportCustomerType(),
        'date' => now(),
        'total_price' => 10000,
        'total_items' => 1,
    ]);

    Transaction::create([
        'user_id' => $admin->id,
        ...reportCustomerType(),
        'date' => now()->subDay(),
        'total_price' => 20000,
        'total_items' => 1,
    ]);

    $this->actingAs($admin)
        ->get(route('reports.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Reports/Index')
            ->where('period.time', '1')
            ->where('timeAsText', 'Hari Ini ('.now()->format('d/m/Y').')')
            ->missing('items')
            ->where('totalSales', 10000));

    $this->get(route('reports.index', ['time' => '5']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Reports/Index')
            ->where('period.time', '5')
            ->where('timeAsText', 'Semua Waktu')
            ->where('totalSales', 30000));

    $this->get(route('reports.transactions'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Reports/Transactions')
            ->where('period.time', '1')
            ->has('items', 1)
            ->where('items.0.id', $today->id)
            ->missing('salesTrend')
            ->missing('topProducts'));

    $filters = ['time' => '5', 'per_page' => 1, 'page' => 2];

    $this->get(route('reports.transactions', $filters))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('period.time', '5')
            ->where('meta.current_page', 2)
            ->where('meta.total_items', 2)
            ->has('items', 1));

    $this->get(route('reports.show', ['transaction' => $today->id, ...$filters]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Reports/Show')
            ->where('backUrl', route('reports.transactions', $filters)));
});

test('grafik merangkum seluruh transaksi pada periode laporan', function () {
    $this->withoutVite();
    $this->travelTo(now()->setDate(2026, 11, 1)->setTime(12, 0));
    $admin = User::factory()->create(['role' => UserRole::ADMIN->value]);
    $product = Product::create(['name' => 'Vitamin C', 'unit_id' => unitId()]);
    $otherProduct = Product::create(['name' => 'Kapas', 'unit_id' => unitId('Pack')]);

    foreach ([
        [now()->setTime(9, 15), $product, 2, 5000],
        [now()->setTime(9, 45), $otherProduct, 1, 20000],
        [now()->subDay(), $product, 4, 5000],
    ] as [$date, $soldProduct, $quantity, $price]) {
        $sale = Transaction::create([
            'user_id' => $admin->id,
            ...reportCustomerType(),
            'date' => $date,
            'total_price' => $price * $quantity,
            'total_items' => $quantity,
        ]);

        $sale->items()->create([
            'product_id' => $soldProduct->id,
            'quantity' => $quantity,
            'price' => $price,
            'unit' => $soldProduct->unit->name,
        ]);
    }
    $product->delete();

    $this->actingAs($admin)
        ->get(route('reports.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->missing('items')
            ->where('salesTrend.interval', 'hour')
            ->where('salesTrend.points.8.transactions', 0)
            ->where('salesTrend.points.9.period', '2026-11-01T09:00:00')
            ->where('salesTrend.points.9.transactions', 2)
            ->where('salesTrend.points.9.sales', 30000)
            ->where('topProducts.0.name', 'Vitamin C')
            ->where('topProducts.0.quantity', 2)
            ->where('topProducts.0.sales', 10000)
            ->where('topProducts.1.name', 'Kapas'));

    $this->get(route('reports.index', ['time' => '5']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('salesTrend.interval', 'month')
            ->has('salesTrend.points', 2)
            ->where('salesTrend.points.0.period', '2026-10-01T00:00:00')
            ->where('salesTrend.points.0.sales', 20000)
            ->where('salesTrend.points.1.sales', 30000)
            ->where('topProducts.0.quantity', 6));
});

test('admin dapat mengunduh nota transaksi sebagai PDF', function () {
    $admin = User::factory()->create(['role' => UserRole::ADMIN->value]);
    $cashier = User::factory()->create(['role' => UserRole::CASHIER->value]);
    $product = Product::create(['name' => 'Vitamin C', 'unit_id' => unitId()]);
    $sale = Transaction::create([
        'user_id' => $cashier->id,
        ...reportCustomerType(),
        'date' => now(),
        'customer_name' => 'Pelanggan Uji',
        'total_price' => 10000,
        'total_items' => 2,
    ]);
    $sale->items()->create([
        'product_id' => $product->id,
        'price' => 5000,
        'quantity' => 2,
        'unit' => 'Botol',
    ]);
    $product->delete();
    $url = route('reports.receipt', $sale);

    $this->actingAs($cashier)->get($url)->assertForbidden();

    $response = $this->actingAs($admin)->get($url)
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertDownload('nota-transaksi-'.$sale->id.'.pdf');

    expect($response->getContent())->toStartWith('%PDF-');
});
