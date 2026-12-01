<?php

namespace App\Support;

/**
 * The separate domain online receipts are served from (RECEIPT_PUBLIC_URL).
 */
final class PublicReceiptHost
{
    /**
     * Host of RECEIPT_PUBLIC_URL, or null when receipts are served from the
     * app's own domain (not set, or the same host as APP_URL).
     */
    public static function host(): ?string
    {
        $host = parse_url((string) config('receipts.public_url'), PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return null;
        }

        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);

        return strcasecmp($host, (string) $appHost) === 0 ? null : strtolower($host);
    }
}
