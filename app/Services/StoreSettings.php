<?php

namespace App\Services;

use App\Enums\ReceiptPaperSize;
use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Store identity and receipt printing settings, kept in the settings table
 * and edited on the "Pengaturan" page.
 *
 * The images are stored on the private local disk (inside the persisted
 * storage volume) and served through a route, so they do not depend on
 * storage:link.
 */
class StoreSettings
{
    public const NAME_KEY = 'store.name';

    public const ADDRESS_KEY = 'store.address';

    public const SHOW_PRINT_DIALOG_KEY = 'receipt.show_print_dialog';

    public const PAPER_SIZE_KEY = 'receipt.paper_size';

    /**
     * The images the store can upload, each with the setting key that holds
     * its path: the logo in the app's sidebar, the browser tab icon, and the
     * black-and-white logo printed on receipts.
     */
    public const IMAGES = [
        'web_logo' => 'store.web_logo_path',
        'favicon' => 'store.favicon_path',
        'receipt_logo' => 'receipt.logo_path',
    ];

    private const KEYS = [
        self::NAME_KEY,
        self::ADDRESS_KEY,
        self::SHOW_PRINT_DIALOG_KEY,
        self::PAPER_SIZE_KEY,
        ...self::IMAGES,
    ];

    private const IMAGE_DIRECTORY = 'store';

    private const DISK = 'local';

    /**
     * @var array<string, string|null>|null
     */
    private ?array $values = null;

    public function name(): ?string
    {
        return $this->stored(self::NAME_KEY);
    }

    public function address(): ?string
    {
        return $this->stored(self::ADDRESS_KEY);
    }

    /**
     * Path of an image on the local disk, or null when there is none
     * (never uploaded, removed, or the file has gone missing).
     */
    public function imagePath(string $image): ?string
    {
        $path = $this->stored($this->imageKey($image));

        return $path !== null && Storage::disk(self::DISK)->exists($path) ? $path : null;
    }

    /**
     * URL of an image. The file name changes on every upload, so it doubles
     * as a cache buster.
     */
    public function imageUrl(string $image): ?string
    {
        $path = $this->imagePath($image);

        return $path !== null
            ? route('settings.image', ['image' => $image, 'v' => basename($path)])
            : null;
    }

    /**
     * Whether the cashier page offers to print the receipt right after a sale.
     * On unless turned off.
     */
    public function showPrintDialog(): bool
    {
        return $this->stored(self::SHOW_PRINT_DIALOG_KEY) !== '0';
    }

    public function paperSize(): ReceiptPaperSize
    {
        return ReceiptPaperSize::tryFrom($this->stored(self::PAPER_SIZE_KEY) ?? '')
            ?? ReceiptPaperSize::THERMAL_80;
    }

    /**
     * Changes whenever any setting changes (an uploaded image gets a new
     * file name), so caches of pages built from the settings can key on it.
     */
    public function version(): string
    {
        $this->stored(self::NAME_KEY);

        return md5(serialize(array_map(fn ($key) => $this->values[$key] ?? null, self::KEYS)));
    }

    /**
     * @return array{name: ?string, address: ?string, web_logo_url: ?string, favicon_url: ?string, receipt_logo_url: ?string, show_print_dialog: bool, paper_size: string}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name(),
            'address' => $this->address(),
            'web_logo_url' => $this->imageUrl('web_logo'),
            'favicon_url' => $this->imageUrl('favicon'),
            'receipt_logo_url' => $this->imageUrl('receipt_logo'),
            'show_print_dialog' => $this->showPrintDialog(),
            'paper_size' => $this->paperSize()->value,
        ];
    }

    public function saveStore(string $name, string $address): void
    {
        $this->put(self::NAME_KEY, $name);
        $this->put(self::ADDRESS_KEY, $address);
    }

    public function saveReceipt(bool $showPrintDialog, ReceiptPaperSize $paperSize): void
    {
        $this->put(self::SHOW_PRINT_DIALOG_KEY, $showPrintDialog ? '1' : '0');
        $this->put(self::PAPER_SIZE_KEY, $paperSize->value);
    }

    /**
     * Store a new image, then delete the old file so it does not pile up.
     */
    public function replaceImage(string $image, UploadedFile $file): void
    {
        $key = $this->imageKey($image);
        $oldPath = $this->stored($key);
        $newPath = $file->store(self::IMAGE_DIRECTORY, self::DISK);

        if ($newPath === false) {
            throw new RuntimeException('Gambar gagal disimpan.');
        }

        $this->put($key, $newPath);
        $this->deleteFile($oldPath);
    }

    public function removeImage(string $image): void
    {
        $key = $this->imageKey($image);

        $this->deleteFile($this->stored($key));
        $this->put($key, null);
    }

    private function imageKey(string $image): string
    {
        return self::IMAGES[$image] ?? throw new InvalidArgumentException("Gambar [{$image}] tidak dikenal.");
    }

    private function deleteFile(?string $path): void
    {
        if ($path !== null && Storage::disk(self::DISK)->exists($path)) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    private function put(string $key, ?string $value): void
    {
        Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);

        if ($this->values !== null) {
            $this->values[$key] = $value;
        }
    }

    /**
     * Read a stored setting. All keys are loaded with one query on first use.
     * Any failure (no settings table yet, database unavailable) counts as not
     * set, so pages still render with defaults.
     */
    private function stored(string $key): ?string
    {
        if ($this->values === null) {
            try {
                $this->values = Setting::query()
                    ->whereIn('key', self::KEYS)
                    ->pluck('value', 'key')
                    ->all();
            } catch (Throwable) {
                return null;
            }
        }

        $value = $this->values[$key] ?? null;

        return filled($value) ? (string) $value : null;
    }
}
