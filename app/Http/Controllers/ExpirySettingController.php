<?php

namespace App\Http\Controllers;

use App\Services\ExpiryMonitor;
use App\Services\ExpirySettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'default_return_days' => 'required|integer|min:0|max:'.ExpiryMonitor::MAX_RETURN_DAYS,
        ], [
            'default_return_days.required' => 'Default batas retur tidak boleh kosong.',
            'default_return_days.integer' => 'Default batas retur harus berupa angka bulat.',
            'default_return_days.min' => 'Default batas retur minimal 0 hari.',
            'default_return_days.max' => 'Default batas retur maksimal '.ExpiryMonitor::MAX_RETURN_DAYS.' hari.',
        ]);

        $this->settings->saveDefaultReturnDays((int) $validated['default_return_days']);

        return redirect()->route('settings.expiry.edit')->with('success', 'Pengaturan kedaluwarsa berhasil disimpan.');
    }
}
