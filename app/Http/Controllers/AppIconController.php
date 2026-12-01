<?php

namespace App\Http\Controllers;

use App\Services\StoreSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * The home-screen icon of the installed app (PWA): the store's logo from
 * Pengaturan, scaled to a square PNG. Without an uploaded logo (or if it
 * cannot be read) it falls back to the default Apotek Redho icon.
 */
class AppIconController extends Controller
{
    public const SIZES = [180, 192, 512];

    public function __construct(private readonly StoreSettings $settings) {}

    public function show(int $size): Response|RedirectResponse
    {
        abort_unless(in_array($size, self::SIZES, true), 404);

        $png = $this->logoAsSquarePng($size);

        if ($png === null) {
            return redirect('/icons/icon-'.($size === 512 ? 512 : 192).'.png');
        }

        return response($png, 200, [
            'Content-Type' => 'image/png',
            // The URL carries the logo's file name (?v=), so a new logo is a new URL.
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    private function logoAsSquarePng(int $size): ?string
    {
        $path = $this->settings->imagePath('web_logo');

        if ($path === null || ! extension_loaded('gd')) {
            return null;
        }

        try {
            $source = @imagecreatefromstring(Storage::disk('local')->get($path));
            $width = $source ? imagesx($source) : 0;
            $height = $source ? imagesy($source) : 0;

            if (! $source || $width < 1 || $height < 1) {
                return null;
            }

            // White square with ~10% padding so the logo is not cropped by a
            // round or rounded-square launcher mask.
            $canvas = imagecreatetruecolor($size, $size);
            imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));

            $box = (int) round($size * 0.8);
            $scale = min($box / $width, $box / $height);
            $newWidth = max(1, (int) round($width * $scale));
            $newHeight = max(1, (int) round($height * $scale));

            imagealphablending($canvas, true);
            imagecopyresampled(
                $canvas, $source,
                intdiv($size - $newWidth, 2), intdiv($size - $newHeight, 2), 0, 0,
                $newWidth, $newHeight, $width, $height,
            );

            ob_start();
            imagepng($canvas);

            return ob_get_clean() ?: null;
        } catch (Throwable) {
            return null;
        }
    }
}
