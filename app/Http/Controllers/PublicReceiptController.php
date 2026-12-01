<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Services\ReceiptRenderer;
use App\Services\StoreSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The online receipt behind the link printed on receipts
 * (https://<RECEIPT_PUBLIC_URL host>/n/<code>) and its PDF download. Public:
 * anyone with the link can open it, so it shows no phone number, masks the
 * customer's name and asks search engines not to index it.
 *
 * Against spam: per-IP limits on the routes (AppServiceProvider), a tighter
 * limit on wrong codes here, and the rendered page and PDF are cached, so
 * repeat visits cost one indexed lookup instead of a render.
 */
class PublicReceiptController extends Controller
{
    private const HEADERS = [
        'Cache-Control' => 'private, no-store',
        'Referrer-Policy' => 'no-referrer',
        'X-Robots-Tag' => 'noindex, nofollow',
    ];

    /**
     * Wrong codes one IP may try per window before it is turned away: enough
     * for typos, too few to guess codes at random.
     */
    private const MISS_LIMIT = 10;

    private const MISS_WINDOW_SECONDS = 600;

    /**
     * Sales do not change after the fact; the cache only lags a renamed
     * product. Store settings are part of the key, so editing them shows at once.
     */
    private const CACHE_SECONDS = 86400;

    public function __construct(
        private readonly ReceiptRenderer $renderer,
        private readonly StoreSettings $settings,
    ) {}

    public function show(Request $request, string $code): Response
    {
        $transaction = $this->find($request, $code);

        if (! $transaction instanceof Transaction) {
            return $transaction;
        }

        $html = Cache::remember(
            $this->cacheKey($transaction, 'html'),
            self::CACHE_SECONDS,
            fn () => $this->renderer->publicHtml($transaction),
        );

        return response($html, 200, [...self::HEADERS, 'Content-Type' => 'text/html; charset=UTF-8']);
    }

    /**
     * The same detail page as a PDF (A4), not the thermal receipt layout.
     */
    public function download(Request $request, string $code): Response
    {
        $transaction = $this->find($request, $code);

        if (! $transaction instanceof Transaction) {
            return $transaction;
        }

        // Base64: the database cache store keeps values as text.
        $pdf = base64_decode(Cache::remember(
            $this->cacheKey($transaction, 'pdf'),
            self::CACHE_SECONDS,
            fn () => base64_encode($this->renderer->publicPdf($transaction)),
        ));

        return response($pdf, 200, [
            ...self::HEADERS,
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$this->renderer->filename($transaction).'"',
        ]);
    }

    /**
     * The friendly "too many requests" page, also used by the route limits.
     *
     * @param  array<string, string>  $headers  Rate limit headers (Retry-After, ...).
     */
    public static function busyResponse(array $headers = []): Response
    {
        return self::message(
            'Terlalu banyak permintaan',
            'Halaman nota dibuka terlalu sering dari jaringan Anda. Tunggu beberapa menit, lalu coba lagi.',
            429,
            $headers,
        );
    }

    /**
     * The active sale with this code, or the response to send instead:
     * 404 for a wrong or disabled code, 429 once an IP tried too many.
     */
    private function find(Request $request, string $code): Transaction|Response
    {
        $missKey = 'public-receipt-miss:'.$request->ip();

        if (RateLimiter::tooManyAttempts($missKey, self::MISS_LIMIT)) {
            return self::busyResponse(['Retry-After' => (string) RateLimiter::availableIn($missKey)]);
        }

        $transaction = Transaction::query()
            ->where('public_code', $code)
            ->whereNull('public_code_disabled_at')
            ->first();

        // Codes are case-sensitive; compare again in case the database
        // collation is not (MySQL uses a binary one for this column).
        if ($transaction && hash_equals((string) $transaction->public_code, $code)) {
            return $transaction;
        }

        RateLimiter::hit($missKey, self::MISS_WINDOW_SECONDS);

        return self::message(
            'Nota tidak ditemukan',
            'Periksa kembali link pada nota Anda, termasuk huruf besar dan kecilnya.',
            404,
        );
    }

    private function cacheKey(Transaction $transaction, string $kind): string
    {
        return 'public-receipt:'.$transaction->id.':'.$kind.':'.$this->settings->version();
    }

    /**
     * @param  array<string, string>  $headers
     */
    private static function message(string $title, string $message, int $status, array $headers = []): Response
    {
        $html = view('receipts.public-message', [
            'store' => app(ReceiptRenderer::class)->store('web_logo', 'receipt_logo'),
            'title' => $title,
            'message' => $message,
        ])->render();

        return response($html, $status, [
            ...self::HEADERS,
            ...$headers,
            'Content-Type' => 'text/html; charset=UTF-8',
        ]);
    }
}
