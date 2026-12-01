<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        \App\Console\Commands\BackupDatabaseToTelegram::class,
    ])
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->statefulApi();

        // The online receipt domain serves receipt pages only.
        $middleware->prepend(\App\Http\Middleware\RestrictPublicReceiptHost::class);

        // No AddLinkHeadersForPreloadedAssets: it repeated every preloaded
        // script as a Link header (3 KB+ and growing with each page), which
        // pushed responses past nginx's header buffer (502). The HTML already
        // preloads the same scripts with <link rel="modulepreload">.
        $middleware->web(append: [
            \App\Http\Middleware\EnsureUserIsActive::class,
            \App\Http\Middleware\HandleInertiaRequests::class,
        ]);

        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureUserHasRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
