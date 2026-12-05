<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', [\App\Http\Controllers\HomeController::class, 'index'])->name('home');

// The cashier page used to live at /dashboard; keep old bookmarks working.
Route::redirect('/dashboard', '/pos', 301);

Route::get('/manifest.webmanifest', [\App\Http\Controllers\ManifestController::class, 'show'])->name('manifest');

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

        Route::get('/my-transactions', [\App\Http\Controllers\CashierTransactionController::class, 'index'])->name('my-transactions.index');
        Route::get('/my-transactions/{transaction}', [\App\Http\Controllers\CashierTransactionController::class, 'show'])->name('my-transactions.show');

        Route::post('/cashier', [\App\Http\Controllers\CashierController::class, 'store'])->name('cashier.store');

        // A cashier may only open the receipts of their own sales (TransactionPolicy).
        Route::get('/receipts/{transaction}/print', [\App\Http\Controllers\ReceiptController::class, 'print'])->name('receipts.print');
        Route::get('/receipts/{transaction}/download', [\App\Http\Controllers\ReceiptController::class, 'download'])->name('receipts.download');

        // Expired batches and return deadlines; the follow-up is in the admin group.
        Route::get('/expiry', [\App\Http\Controllers\ExpiryController::class, 'index'])->name('expiry.index');

        Route::resource('product-groups', \App\Http\Controllers\ProductGroupController::class)->only(['index', 'show'])->whereNumber('product_group');
        Route::resource('products', \App\Http\Controllers\ProductController::class)->only(['index', 'show'])->whereNumber('product');

        // Stock opname: cashiers and admins count (cashiers blind); review,
        // completion and cancellation are in the admin group below.
        Route::controller(\App\Http\Controllers\StockOpnameController::class)
            ->prefix('stock-opnames')
            ->name('stock-opnames.')
            ->whereNumber(['stockEvent', 'item', 'product'])
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                Route::get('/{stockEvent}', 'show')->name('show');
                Route::patch('/{stockEvent}', 'update')->name('update');
                Route::post('/{stockEvent}/products', 'addProducts')->name('products.store');
                Route::delete('/{stockEvent}/products/{product}', 'removeProduct')->name('products.destroy');
                Route::post('/{stockEvent}/new-batches', 'addNewBatch')->name('new-batches.store');
                Route::patch('/{stockEvent}/items/{item}', 'count')->name('items.count');
                Route::delete('/{stockEvent}/items/{item}', 'destroyItem')->name('items.destroy');
                Route::post('/{stockEvent}/request-review', 'requestReview')->name('request-review');
                Route::get('/{stockEvent}/sheet', 'sheet')->name('sheet');
                Route::get('/{stockEvent}/sheet.pdf', 'sheetPdf')->name('sheet.pdf');
            });

        // Goods receipts: cashiers and admins enter them; a cashier enters no
        // prices and submits the receipt for an admin's approval.
        Route::get('/stock-events', [\App\Http\Controllers\StockEventController::class, 'index'])->name('stock-events.index');
        Route::post('/stock-events', [\App\Http\Controllers\StockEventController::class, 'store'])->name('stock-events.store');
        Route::get('/stock-events/{stockEvent}', [\App\Http\Controllers\StockEventController::class, 'show'])->whereNumber('stockEvent')->name('stock-events.show');
        Route::patch('/stock-events/{stockEvent}', [\App\Http\Controllers\StockEventController::class, 'update'])->whereNumber('stockEvent')->name('stock-events.update');
        Route::post('/stock-events/{stockEvent}/items', [\App\Http\Controllers\StockEventController::class, 'storeItem'])->whereNumber('stockEvent')->name('stock-events.items.store');
        Route::patch('/stock-events/{stockEvent}/items/{item}', [\App\Http\Controllers\StockEventController::class, 'updateItem'])->whereNumber(['stockEvent', 'item'])->name('stock-events.items.update');
        Route::delete('/stock-events/{stockEvent}/items/{item}', [\App\Http\Controllers\StockEventController::class, 'destroyItem'])->whereNumber(['stockEvent', 'item'])->name('stock-events.items.destroy');
        Route::post('/stock-events/{stockEvent}/submit', [\App\Http\Controllers\StockEventController::class, 'submit'])->whereNumber('stockEvent')->name('stock-events.submit');

        // Purchase orders (Pemesanan): a supplier's draft is shared; cashiers
        // add lines without prices and submit it, an admin orders, closes
        // or sends it back (admin group below).
        Route::controller(\App\Http\Controllers\PurchaseOrderController::class)
            ->prefix('purchase-orders')
            ->name('purchase-orders.')
            ->whereNumber(['purchaseOrder', 'item', 'product'])
            ->scopeBindings()
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                Route::get('/{purchaseOrder}', 'show')->name('show');
                Route::patch('/{purchaseOrder}', 'update')->name('update');
                Route::get('/{purchaseOrder}/products/{product}/open-orders', 'openOrders')->withoutScopedBindings()->name('open-orders');
                Route::post('/{purchaseOrder}/items', 'storeItem')->name('items.store');
                Route::patch('/{purchaseOrder}/items/{item}', 'updateItem')->name('items.update');
                Route::delete('/{purchaseOrder}/items/{item}', 'destroyItem')->name('items.destroy');
                Route::post('/{purchaseOrder}/submit', 'submit')->name('submit');
                Route::post('/{purchaseOrder}/cancel', 'cancel')->name('cancel');
                // Open the user's goods receipt for the order's goods.
                Route::post('/{purchaseOrder}/receive', 'receive')->name('receive');
                Route::get('/{purchaseOrder}/letter', 'letter')->name('letter');
                Route::get('/{purchaseOrder}/letter.pdf', 'letterPdf')->name('letter.pdf');
            });

        // Stock out (Barang Keluar): cashiers and admins enter it per batch; a
        // cashier submits it for an admin's approval (admin group below).
        Route::controller(\App\Http\Controllers\StockOutController::class)
            ->prefix('stock-outs')
            ->name('stock-outs.')
            ->whereNumber(['stockEvent', 'item', 'product'])
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                // From the expiry monitor: batches to destroy.
                Route::post('/disposal-batches', 'addForDisposal')->name('disposal-batches.store');
                Route::get('/{stockEvent}', 'show')->name('show');
                Route::patch('/{stockEvent}', 'update')->name('update');
                Route::get('/{stockEvent}/products/{product}/batches', 'batches')->name('batches');
                Route::post('/{stockEvent}/items', 'storeItem')->name('items.store');
                Route::patch('/{stockEvent}/items/{item}', 'updateItem')->name('items.update');
                Route::delete('/{stockEvent}/items/{item}', 'destroyItem')->name('items.destroy');
                Route::post('/{stockEvent}/submit', 'submit')->name('submit');
                Route::post('/{stockEvent}/cancel', 'cancel')->name('cancel');
                Route::get('/{stockEvent}/disposal-report', 'disposalReport')->name('disposal-report');
                Route::get('/{stockEvent}/disposal-report.pdf', 'disposalReportPdf')->name('disposal-report.pdf');
            });
    });

    // The cashier skipped or finished the menu tour.
    Route::post('/menu-tour/seen', [\App\Http\Controllers\MenuTourController::class, 'store'])
        ->middleware('role:cashier')
        ->name('menu-tour.seen');

    Route::middleware('role:admin')->group(function () {
        Route::patch('/expiry/follow-up', [\App\Http\Controllers\ExpiryController::class, 'followUp'])->name('expiry.follow-up');

        // Goods receipt approval: only an admin enters the purchase prices and
        // completes or cancels a receipt (stock only changes on completion).
        Route::post('/stock-events/{stockEvent}/complete', [\App\Http\Controllers\StockEventController::class, 'complete'])->whereNumber('stockEvent')->name('stock-events.complete');
        Route::post('/stock-events/{stockEvent}/cancel', [\App\Http\Controllers\StockEventController::class, 'cancel'])->whereNumber('stockEvent')->name('stock-events.cancel');

        // Purchase order approval: only an admin sends the order out, closes it
        // or sends it back to the cashiers.
        Route::controller(\App\Http\Controllers\PurchaseOrderController::class)
            ->prefix('purchase-orders')
            ->name('purchase-orders.')
            ->whereNumber('purchaseOrder')
            ->group(function () {
                Route::post('/{purchaseOrder}/return', 'returnToSubmitter')->name('return');
                Route::post('/{purchaseOrder}/order', 'order')->name('order');
                Route::post('/{purchaseOrder}/close', 'close')->name('close');
            });

        // Stock out approval: only an admin takes the stock out of the batches.
        Route::controller(\App\Http\Controllers\StockOutController::class)
            ->prefix('stock-outs')
            ->name('stock-outs.')
            ->whereNumber('stockEvent')
            ->group(function () {
                Route::post('/{stockEvent}/return', 'returnToSubmitter')->name('return');
                Route::post('/{stockEvent}/complete', 'complete')->name('complete');
            });

        // Stock opname review: only an admin sees the system stock and applies the counts.
        Route::controller(\App\Http\Controllers\StockOpnameController::class)
            ->prefix('stock-opnames')
            ->name('stock-opnames.')
            ->whereNumber('stockEvent')
            ->group(function () {
                Route::post('/{stockEvent}/match-system', 'matchSystem')->name('match-system');
                Route::post('/{stockEvent}/return', 'returnToCounter')->name('return');
                Route::post('/{stockEvent}/complete', 'complete')->name('complete');
                Route::post('/{stockEvent}/cancel', 'cancel')->name('cancel');
            });

        Route::resource('product-groups', \App\Http\Controllers\ProductGroupController::class)->only(['create', 'store', 'edit', 'update']);
        Route::resource('products', \App\Http\Controllers\ProductController::class)->only(['create', 'store', 'edit', 'update']);
        Route::delete('/product-groups/{product_group}', [\App\Http\Controllers\ProductGroupController::class, 'destroy'])->name('product-groups.destroy');
        Route::delete('/products/{product}', [\App\Http\Controllers\ProductController::class, 'destroy'])->name('products.destroy');
        // Split the base unit into a smaller one, rescaling stock and prices.
        Route::post('/products/{product}/split-base-unit', [\App\Http\Controllers\ProductBaseUnitController::class, 'split'])->name('products.split-base-unit');

        Route::get('/reports', [\App\Http\Controllers\ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/stream', [\App\Http\Controllers\ReportController::class, 'stream'])->name('reports.stream');
        Route::get('/reports/top-products', [\App\Http\Controllers\ReportController::class, 'topProductsPage'])->name('reports.top-products');
        Route::get('/reports/daily', [\App\Http\Controllers\ReportController::class, 'daily'])->name('reports.daily');
        Route::get('/reports/products', [\App\Http\Controllers\ReportController::class, 'products'])->name('reports.products');
        Route::get('/reports/transactions', [\App\Http\Controllers\ReportController::class, 'transactions'])->name('reports.transactions');
        Route::get('/reports/exports', [\App\Http\Controllers\ReportExportController::class, 'index'])->name('reports.exports.index');
        Route::post('/reports/exports', [\App\Http\Controllers\ReportExportController::class, 'store'])->name('reports.exports.store');
        Route::get('/reports/exports/{export}/download', [\App\Http\Controllers\ReportExportController::class, 'download'])->name('reports.exports.download');
        Route::patch('/reports/{transaction}/public-link', [\App\Http\Controllers\ReportController::class, 'updatePublicLink'])->name('reports.public-link');
        Route::get('/reports/{transaction}/receipt', [\App\Http\Controllers\ReportController::class, 'receipt'])->name('reports.receipt');
        Route::get('/reports/{transaction}', [\App\Http\Controllers\ReportController::class, 'show'])->name('reports.show');

        Route::get('/settings', [\App\Http\Controllers\SettingController::class, 'edit'])->name('settings.edit');
        Route::get('/settings/store', [\App\Http\Controllers\SettingController::class, 'editStore'])->name('settings.store.edit');
        // POST, not PUT: the forms upload files, which PHP only parses on POST.
        Route::post('/settings/store', [\App\Http\Controllers\SettingController::class, 'updateStore'])->name('settings.store.update');
        Route::get('/settings/receipt', [\App\Http\Controllers\SettingController::class, 'editReceipt'])->name('settings.receipt.edit');
        Route::post('/settings/receipt', [\App\Http\Controllers\SettingController::class, 'updateReceipt'])->name('settings.receipt.update');
        Route::get('/settings/stock-opname', [\App\Http\Controllers\StockOpnameSettingController::class, 'edit'])->name('settings.stock-opname.edit');
        Route::put('/settings/stock-opname', [\App\Http\Controllers\StockOpnameSettingController::class, 'update'])->name('settings.stock-opname.update');
        Route::get('/settings/expiry', [\App\Http\Controllers\ExpirySettingController::class, 'edit'])->name('settings.expiry.edit');
        Route::put('/settings/expiry', [\App\Http\Controllers\ExpirySettingController::class, 'update'])->name('settings.expiry.update');
        Route::get('/settings/purchase-order', [\App\Http\Controllers\PurchaseOrderSettingController::class, 'edit'])->name('settings.purchase-order.edit');
        Route::put('/settings/purchase-order', [\App\Http\Controllers\PurchaseOrderSettingController::class, 'update'])->name('settings.purchase-order.update');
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
        Route::resource('pharmacists', \App\Http\Controllers\PharmacistController::class)->except('show');
        Route::resource('suppliers', \App\Http\Controllers\SupplierController::class);
        Route::resource('drug-classes', \App\Http\Controllers\DrugClassController::class)->except('show');
        Route::resource('drug-categories', \App\Http\Controllers\DrugCategoryController::class)->except('show');
        Route::resource('units', \App\Http\Controllers\UnitController::class)->except('show');
        Route::resource('shelves', \App\Http\Controllers\ShelfController::class)->except('show');
        Route::resource('customer-types', \App\Http\Controllers\CustomerTypeController::class)->except('show');
        Route::resource('payment-methods', \App\Http\Controllers\PaymentMethodController::class)->except('show');
    });
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
});

require __DIR__.'/auth.php';
