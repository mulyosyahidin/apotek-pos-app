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

    public function edit(): Response
    {
        return Inertia::render('Settings/Edit', [
            'settings' => $this->settings->toArray(),
            'paperSizes' => collect(ReceiptPaperSize::cases())->map(fn (ReceiptPaperSize $size) => [
                'value' => $size->value,
                'label' => $size->label(),
                'description' => $size->description(),
            ])->values(),
            'success' => session('success'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'address' => ['required', 'string', 'max:255'],
            'web_logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'remove_web_logo' => ['boolean'],
            'favicon' => ['nullable', 'file', 'mimes:png,ico', 'max:512'],
            'remove_favicon' => ['boolean'],
            // No WEBP: the receipt PDF (Dompdf) only reliably renders PNG and JPG.
            'receipt_logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:1024'],
            'remove_receipt_logo' => ['boolean'],
            'show_print_dialog' => ['required', 'boolean'],
            'paper_size' => ['required', Rule::enum(ReceiptPaperSize::class)],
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
            'receipt_logo.image' => 'Logo nota harus berupa gambar.',
            'receipt_logo.mimes' => 'Logo nota harus berformat PNG atau JPG.',
            'receipt_logo.max' => 'Ukuran logo nota maksimal 1 MB.',
            'show_print_dialog.required' => 'Pilihan dialog cetak nota tidak boleh kosong.',
            'paper_size.required' => 'Pilih jenis printer nota.',
            'paper_size.enum' => 'Jenis printer nota tidak valid.',
        ]);

        $this->settings->saveStore(trim($validated['name']), trim($validated['address']));
        $this->settings->saveReceipt(
            $request->boolean('show_print_dialog'),
            ReceiptPaperSize::from($validated['paper_size']),
        );

        foreach (array_keys(StoreSettings::IMAGES) as $image) {
            if ($request->hasFile($image)) {
                $this->settings->replaceImage($image, $request->file($image));
            } elseif ($request->boolean('remove_'.$image)) {
                $this->settings->removeImage($image);
            }
        }

        return redirect()->route('settings.edit')->with('success', 'Pengaturan berhasil disimpan.');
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
