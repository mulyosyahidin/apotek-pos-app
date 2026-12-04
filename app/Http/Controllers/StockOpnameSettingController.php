<?php

namespace App\Http\Controllers;

use App\Enums\OpnameSalesBlock;
use App\Http\Requests\Setting\UpdateStockOpnameSettingRequest;
use App\Services\StockOpnameSettings;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class StockOpnameSettingController extends Controller
{
    public function __construct(private readonly StockOpnameSettings $settings) {}

    public function edit(): Response
    {
        return Inertia::render('Settings/StockOpname', [
            'salesBlock' => $this->settings->salesBlock()->value,
            'options' => collect(OpnameSalesBlock::cases())->map(fn (OpnameSalesBlock $block) => [
                'value' => $block->value,
                'label' => $block->label(),
                'description' => $block->description(),
            ])->values(),
            'success' => session('success'),
        ]);
    }

    public function update(UpdateStockOpnameSettingRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $this->settings->saveSalesBlock(OpnameSalesBlock::from($validated['sales_block']));

        return redirect()->route('settings.stock-opname.edit')->with('success', 'Pengaturan stok opname berhasil disimpan.');
    }
}
