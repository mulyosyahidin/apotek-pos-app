<?php

namespace App\Http\Controllers;

use App\Services\StoreSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

/**
 * Web app manifest that lets the site be installed on a phone (PWA).
 * Public: the browser fetches it without credentials.
 */
class ManifestController extends Controller
{
    public function __construct(private readonly StoreSettings $settings) {}

    public function show(): JsonResponse
    {
        $name = $this->settings->name() ?: 'Kasir Apotek';
        $path = $this->settings->imagePath('web_logo');
        $version = $path ? basename($path) : null;
        $icon = fn (int $size) => route('app-icon', ['size' => $size, 'v' => $version], false);

        return response()->json([
            'name' => $name,
            'short_name' => Str::limit($name, 12, ''),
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
    }
}
