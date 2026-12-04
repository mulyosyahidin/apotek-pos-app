<?php

namespace App\Http\Controllers;

use App\Http\Requests\Setting\UpdateExpirySettingRequest;
use App\Services\ExpiryMonitor;
use App\Services\ExpirySettings;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ExpirySettingController extends Controller
{
    public function __construct(private readonly ExpirySettings $settings) {}

    public function edit(): Response
    {
        return Inertia::render('Settings/Expiry', [
            'defaultReturnDays' => $this->settings->defaultReturnDays(),
            'maxReturnDays' => ExpiryMonitor::MAX_RETURN_DAYS,
            'success' => session('success'),
        ]);
    }

    public function update(UpdateExpirySettingRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $this->settings->saveDefaultReturnDays((int) $validated['default_return_days']);

        return redirect()->route('settings.expiry.edit')->with('success', 'Pengaturan kedaluwarsa berhasil disimpan.');
    }
}
