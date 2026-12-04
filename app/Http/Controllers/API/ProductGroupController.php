<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProductGroup\SearchProductGroupRequest;
use App\Models\ProductGroup;

class ProductGroupController extends Controller
{
    public function search(SearchProductGroupRequest $request)
    {
        $search = $request->input('search');

        if (! $search) {
            return response()->json([]);
        }

        // Names that start with the search come first, then by name, so the
        // top result is the closest match rather than the oldest group.
        $productGroups = ProductGroup::where('name', 'like', "%$search%")
            ->select(['id', 'name', 'category'])
            ->orderByRaw('CASE WHEN name LIKE ? THEN 0 ELSE 1 END', [$search.'%'])
            ->orderBy('name')
            ->limit(10)
            ->get();

        return response()->json($productGroups);
    }
}
