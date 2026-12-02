<?php

namespace App\Http\Controllers;

use App\Enums\OpnameSalesBlock;
use App\Services\StockOpnameSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'sales_block' => ['required', Rule::enum(OpnameSalesBlock::class)],
        ], [
            'sales_block.required' => 'Pilih aturan penjualan selama stok opname.',
            'sales_block.enum' => 'Pilihan tidak valid.',
        ]);

        $this->settings->saveSalesBlock(OpnameSalesBlock::from($validated['sales_block']));

        return redirect()->route('settings.stock-opname.edit')->with('success', 'Pengaturan stok opname berhasil disimpan.');
    }
}
