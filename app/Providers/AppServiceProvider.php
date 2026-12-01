<?php

namespace App\Providers;

use App\Http\Controllers\PublicReceiptController;
use App\Services\StoreSettings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpFoundation\Response;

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

        // Online receipts are public: limit how often one visitor (IP) can
        // open them, more strictly for the heavier PDF. Wrong codes have their
        // own, tighter limit in PublicReceiptController. Each limit needs its
        // own key, or they would share one counter.
        // $request->ip() is the visitor: the nginx container resolves it from
        // X-Forwarded-For (realip, trusting Cloudflare and Docker ranges) and
        // passes it as REMOTE_ADDR. Do not trust proxies in Laravel on top of
        // that ('*' would make X-Forwarded-For spoofable).
        RateLimiter::for('public-receipts', fn (Request $request) => [
            Limit::perMinute(30)->by('minute:'.$request->ip())->response($this->publicReceiptBusy(...)),
            Limit::perHour(300)->by('hour:'.$request->ip())->response($this->publicReceiptBusy(...)),
        ]);
        RateLimiter::for('public-receipts-pdf', fn (Request $request) => [
            Limit::perMinute(5)->by('pdf-minute:'.$request->ip())->response($this->publicReceiptBusy(...)),
            Limit::perHour(50)->by('pdf-hour:'.$request->ip())->response($this->publicReceiptBusy(...)),
        ]);
    }

    /**
     * The friendly "too many requests" page of the online receipt.
     *
     * @param  array<string, string>  $headers
     */
    private function publicReceiptBusy(Request $request, array $headers): Response
    {
        return PublicReceiptController::busyResponse($headers);
    }
}
