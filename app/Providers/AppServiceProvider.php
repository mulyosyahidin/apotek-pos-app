<?php

namespace App\Providers;

use App\Services\StoreSettings;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if (config('app.env') === 'production' && request()->server(key: 'HTTP_X_FORWARDED_PROTO') === 'https') {
            \URL::forceScheme(scheme: 'https');
        }

        // One instance per request: the layout, the shared Inertia props and
        // the settings page all read the store settings with a single query.
        $this->app->scoped(StoreSettings::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);
    }
}
