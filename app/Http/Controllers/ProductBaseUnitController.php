<?php

namespace App\Http\Controllers;

use App\Http\Requests\Product\SplitBaseUnitRequest;
use App\Models\Product;
use App\Models\Unit;
use App\Services\BaseUnitSplitService;
use Illuminate\Http\RedirectResponse;

class ProductBaseUnitController extends Controller
{
    /**
     * Split the product's base unit into a smaller one (see BaseUnitSplitService).
     */
    public function split(SplitBaseUnitRequest $request, Product $product, BaseUnitSplitService $service): RedirectResponse
    {
        $data = $request->validated();
        $unit = Unit::findOrFail($data['unit_id']);

        $service->split($product, $unit, (int) $data['factor'], $data['general_sell_price'], $request->user());

        return redirect()->route('products.show', $product)->with('success', 'Satuan dasar diubah menjadi '.$unit->name);
    }
}
