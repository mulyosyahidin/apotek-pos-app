<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', [\App\Http\Controllers\HomeController::class, 'index'])->name('home');

// The cashier page used to live at /dashboard; keep old bookmarks working.
Route::redirect('/dashboard', '/pos', 301);

// Web app manifest: lets the site be installed on a phone (PWA). Public,
// the browser fetches it without credentials.
Route::get('/manifest.webmanifest', function () {
    $settings = app(\App\Services\StoreSettings::class);
    $name = $settings->name() ?: 'Kasir Apotek';
    // The store's logo from Pengaturan; ?v= changes with the uploaded file.
    $version = ($path = $settings->imagePath('web_logo')) ? basename($path) : null;
    $icon = fn (int $size) => route('app-icon', ['size' => $size, 'v' => $version], false);

    return response()->json([
        'name' => $name,
        'short_name' => \Illuminate\Support\Str::limit($name, 12, ''),
        'start_url' => '/pos',
        'scope' => '/',
        'display' => 'standalone',
        'orientation' => 'any',
        'background_color' => '#ffffff',
        'theme_color' => '#0E4D43',
        'icons' => [
            ['src' => $icon(192), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => $icon(512), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ],
    ], 200, ['Content-Type' => 'application/manifest+json']);
})->name('manifest');

// Home-screen icon of the installed app, made from the store's logo.
Route::get('/app-icon/{size}', [\App\Http\Controllers\AppIconController::class, 'show'])
    ->whereIn('size', \App\Http\Controllers\AppIconController::SIZES)
    ->name('app-icon');

// Store logos and favicon. Public: the favicon also shows on the login page.
Route::get('/settings/images/{image}', [\App\Http\Controllers\SettingController::class, 'image'])
    ->whereIn('image', array_keys(\App\Services\StoreSettings::IMAGES))
    ->name('settings.image');

// Online receipt, e.g. https://abc.com/n/hsgA78 (+ /pdf to download it):
// public, on its own domain when RECEIPT_PUBLIC_URL is set. No session or
// cookies for visitors.
$publicReceipts = Route::where(['code' => \App\Support\PublicReceiptCode::PATTERN])
    ->withoutMiddleware([
        \Illuminate\Cookie\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
        \App\Http\Middleware\EnsureUserIsActive::class,
        \App\Http\Middleware\HandleInertiaRequests::class,
    ]);

if ($publicReceiptHost = \App\Support\PublicReceiptHost::host()) {
    $publicReceipts->domain($publicReceiptHost);
}

$publicReceipts->group(function () {
    // Limits per visitor IP: see AppServiceProvider (public-receipts*).
    Route::get('/n/{code}', [\App\Http\Controllers\PublicReceiptController::class, 'show'])
        ->middleware('throttle:public-receipts')
        ->name('receipts.public');
    Route::get('/n/{code}/pdf', [\App\Http\Controllers\PublicReceiptController::class, 'download'])
        ->middleware('throttle:public-receipts-pdf')
        ->name('receipts.public.pdf');
});

Route::group(['middleware' => ['auth']], function () {
    Route::middleware('role:admin,cashier')->group(function () {
        // The cashier (point of sale) page.
        Route::get('/pos', [\App\Http\Controllers\PosController::class, 'index'])->name('pos');

        // The signed-in user's own sales: list, detail and receipt (no totals).
        Route::get('/my-transactions', [\App\Http\Controllers\CashierTransactionController::class, 'index'])->name('my-transactions.index');
        Route::get('/my-transactions/{transaction}', [\App\Http\Controllers\CashierTransactionController::class, 'show'])->name('my-transactions.show');

        Route::post('/cashier', [\App\Http\Controllers\CashierController::class, 'store'])->name('cashier.store');

        // A cashier may only open the receipts of their own sales (TransactionPolicy).
        Route::get('/receipts/{transaction}/print', [\App\Http\Controllers\ReceiptController::class, 'print'])->name('receipts.print');
        Route::get('/receipts/{transaction}/download', [\App\Http\Controllers\ReceiptController::class, 'download'])->name('receipts.download');

        // Cashiers may only look at products and groups; changes are admin-only.
        // The numeric constraint keeps /products/create from matching show.
        Route::resource('product-groups', \App\Http\Controllers\ProductGroupController::class)->only(['index', 'show'])->whereNumber('product_group');
        Route::resource('products', \App\Http\Controllers\ProductController::class)->only(['index', 'show'])->whereNumber('product');
    });

    Route::middleware('role:admin')->group(function () {
        Route::resource('product-groups', \App\Http\Controllers\ProductGroupController::class)->only(['create', 'store', 'edit', 'update']);
        Route::resource('products', \App\Http\Controllers\ProductController::class)->only(['create', 'store', 'edit', 'update']);
        Route::delete('/product-groups/{product_group}', [\App\Http\Controllers\ProductGroupController::class, 'destroy'])->name('product-groups.destroy');
        Route::delete('/products/{product}', [\App\Http\Controllers\ProductController::class, 'destroy'])->name('products.destroy');

        Route::get('/reports', [\App\Http\Controllers\ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/transactions', [\App\Http\Controllers\ReportController::class, 'transactions'])->name('reports.transactions');
        Route::get('/reports/export', [\App\Http\Controllers\ReportController::class, 'export'])->name('reports.export');
        Route::patch('/reports/{transaction}/public-link', [\App\Http\Controllers\ReportController::class, 'updatePublicLink'])->name('reports.public-link');
        Route::get('/reports/{transaction}/receipt', [\App\Http\Controllers\ReportController::class, 'receipt'])->name('reports.receipt');
        Route::get('/reports/{transaction}', [\App\Http\Controllers\ReportController::class, 'show'])->name('reports.show');

        Route::get('/settings', [\App\Http\Controllers\SettingController::class, 'edit'])->name('settings.edit');
        Route::get('/settings/store', [\App\Http\Controllers\SettingController::class, 'editStore'])->name('settings.store.edit');
        // POST, not PUT: the forms upload files, which PHP only parses on POST.
        Route::post('/settings/store', [\App\Http\Controllers\SettingController::class, 'updateStore'])->name('settings.store.update');
        Route::get('/settings/receipt', [\App\Http\Controllers\SettingController::class, 'editReceipt'])->name('settings.receipt.edit');
        Route::post('/settings/receipt', [\App\Http\Controllers\SettingController::class, 'updateReceipt'])->name('settings.receipt.update');
        Route::get('/settings/telegram', [\App\Http\Controllers\TelegramSettingController::class, 'edit'])->name('settings.telegram.edit');
        Route::put('/settings/telegram', [\App\Http\Controllers\TelegramSettingController::class, 'update'])->name('settings.telegram.update');

        Route::get('/backups', [\App\Http\Controllers\DatabaseBackupController::class, 'index'])->name('backups.index');
        Route::post('/backups', [\App\Http\Controllers\DatabaseBackupController::class, 'store'])->name('backups.store');
        Route::get('/backups/{backup}/download', [\App\Http\Controllers\DatabaseBackupController::class, 'download'])->name('backups.download');
        Route::get('/backups/telegram', [\App\Http\Controllers\TelegramBackupController::class, 'index'])->name('telegram-backups.index');
        Route::get('/backups/telegram/{telegramBackup}/download', [\App\Http\Controllers\TelegramBackupController::class, 'download'])->name('telegram-backups.download');

        Route::patch('/cashiers/{cashier}/deactivate', [\App\Http\Controllers\CashierUserController::class, 'deactivate'])->name('cashiers.deactivate');
        Route::patch('/cashiers/{cashier}/activate', [\App\Http\Controllers\CashierUserController::class, 'activate'])->name('cashiers.activate');
        Route::resource('cashiers', \App\Http\Controllers\CashierUserController::class)->except('destroy');
        Route::resource('suppliers', \App\Http\Controllers\SupplierController::class);
        Route::resource('customer-types', \App\Http\Controllers\CustomerTypeController::class)->except('show');
    });
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
});

require __DIR__.'/auth.php';
