<?php

namespace App\Http\Controllers;

use App\Enums\ReceiptPaperSize;
use App\Http\Requests\Setting\UpdateReceiptSettingRequest;
use App\Http\Requests\Setting\UpdateStoreSettingRequest;
use App\Services\StoreSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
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

    public function updateStore(UpdateStoreSettingRequest $request): RedirectResponse
    {
        $validated = $request->validated();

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

    public function updateReceipt(UpdateReceiptSettingRequest $request): RedirectResponse
    {
        $validated = $request->validated();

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
