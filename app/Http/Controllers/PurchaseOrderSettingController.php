<?php

namespace App\Http\Controllers;

use App\Enums\PurchaseOrderNumberReset;
use App\Http\Requests\Setting\UpdatePurchaseOrderSettingRequest;
use App\Services\PurchaseOrderSettings;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The number format of the purchase orders (order letters).
 */
class PurchaseOrderSettingController extends Controller
{
    public function __construct(private readonly PurchaseOrderSettings $settings) {}

    public function edit(): Response
    {
        $numbering = $this->settings->numbering();

        return Inertia::render('Settings/PurchaseOrder', [
            'numberFormat' => $numbering['format'],
            'numberReset' => $numbering['reset']->value,
            'resets' => PurchaseOrderNumberReset::labels(),
            'defaultFormat' => PurchaseOrderSettings::DEFAULT_NUMBER_FORMAT,
            'maxFormatLength' => PurchaseOrderSettings::MAX_FORMAT_LENGTH,
            'success' => session('success'),
        ]);
    }

    public function update(UpdatePurchaseOrderSettingRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $this->settings->save($validated['number_format'], PurchaseOrderNumberReset::from($validated['number_reset']));

        return redirect()->route('settings.purchase-order.edit')->with('success', 'Pengaturan pemesanan berhasil disimpan.');
    }
}
