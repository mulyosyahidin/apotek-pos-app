<?php

namespace App\Http\Controllers;

use App\Enums\ReceiptPaperSize;
use App\Services\StoreSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SettingController extends Controller
{
    public function __construct(
        private readonly StoreSettings $settings,
    ) {}

    public function edit(): RedirectResponse
    {
        return redirect()->route('settings.store.edit');
    }

    public function editStore(): Response
    {
        return Inertia::render('Settings/Store', [
            'settings' => $this->settings->toArray(),
            'success' => session('success'),
        ]);
    }

    public function updateStore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'address' => ['required', 'string', 'max:255'],
            'web_logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'remove_web_logo' => ['boolean'],
            'favicon' => ['nullable', 'file', 'mimes:png,ico', 'max:512'],
            'remove_favicon' => ['boolean'],
        ], [
            'name.required' => 'Nama toko tidak boleh kosong.',
            'name.max' => 'Nama toko maksimal 100 karakter.',
            'address.required' => 'Alamat tidak boleh kosong.',
            'address.max' => 'Alamat maksimal 255 karakter.',
            'web_logo.image' => 'Logo aplikasi harus berupa gambar.',
            'web_logo.mimes' => 'Logo aplikasi harus berformat PNG, JPG, atau WEBP.',
            'web_logo.max' => 'Ukuran logo aplikasi maksimal 1 MB.',
            'favicon.file' => 'Favicon harus berupa file gambar.',
            'favicon.mimes' => 'Favicon harus berformat PNG atau ICO.',
            'favicon.max' => 'Ukuran favicon maksimal 512 KB.',
        ]);

        $this->settings->saveStore(trim($validated['name']), trim($validated['address']));
        $this->syncImages($request, ['web_logo', 'favicon']);

        return redirect()->route('settings.store.edit')->with('success', 'Pengaturan toko berhasil disimpan.');
    }

    public function editReceipt(): Response
    {
        return Inertia::render('Settings/Receipt', [
            'settings' => $this->settings->toArray(),
            'paperSizes' => collect(ReceiptPaperSize::cases())->map(fn (ReceiptPaperSize $size) => [
                'value' => $size->value,
                'label' => $size->label(),
                'description' => $size->description(),
            ])->values(),
            'success' => session('success'),
        ]);
    }

    public function updateReceipt(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            // No WEBP: the receipt PDF (Dompdf) only reliably renders PNG and JPG.
            'receipt_logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:1024'],
            'remove_receipt_logo' => ['boolean'],
            'show_print_dialog' => ['required', 'boolean'],
            'paper_size' => ['required', Rule::enum(ReceiptPaperSize::class)],
        ], [
            'receipt_logo.image' => 'Logo nota harus berupa gambar.',
            'receipt_logo.mimes' => 'Logo nota harus berformat PNG atau JPG.',
            'receipt_logo.max' => 'Ukuran logo nota maksimal 1 MB.',
            'show_print_dialog.required' => 'Pilihan dialog cetak nota tidak boleh kosong.',
            'paper_size.required' => 'Pilih jenis printer nota.',
            'paper_size.enum' => 'Jenis printer nota tidak valid.',
        ]);

        $this->settings->saveReceipt(
            $request->boolean('show_print_dialog'),
            ReceiptPaperSize::from($validated['paper_size']),
        );
        $this->syncImages($request, ['receipt_logo']);

        return redirect()->route('settings.receipt.edit')->with('success', 'Pengaturan print nota berhasil disimpan.');
    }

    /**
     * Upload, or remove, each of the given images according to the request.
     *
     * @param  list<string>  $images
     */
    private function syncImages(Request $request, array $images): void
    {
        foreach ($images as $image) {
            if ($request->hasFile($image)) {
                $this->settings->replaceImage($image, $request->file($image));
            } elseif ($request->boolean('remove_'.$image)) {
                $this->settings->removeImage($image);
            }
        }
    }

    /**
     * Serve an uploaded store image from the private disk. Public, because
     * the favicon also shows on the login page.
     */
    public function image(string $image): StreamedResponse
    {
        $path = $this->settings->imagePath($image);

        abort_if($path === null, 404);

        return Storage::disk('local')->response($path, null, [
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
