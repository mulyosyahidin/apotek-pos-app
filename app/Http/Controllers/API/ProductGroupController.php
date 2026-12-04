<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProductGroup\SearchProductGroupRequest;
use App\Models\Product_group;

class ProductGroupController extends Controller
{
    public function search(SearchProductGroupRequest $request)
    {
        $search = $request->input('search');

        if (! $search) {
            return response()->json([]);
        }

        $productGroups = Product_group::where('name', 'like', "%$search%")
            ->select(['id', 'name', 'category'])
            ->limit(10)
            ->get();

        return response()->json($productGroups);
    }
}
