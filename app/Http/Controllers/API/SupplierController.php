<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\Supplier\SearchSupplierRequest;
use App\Models\Supplier;

class SupplierController extends Controller
{
    public function search(SearchSupplierRequest $request)
    {
        $search = $request->input('search');

        if (! $search) {
            return response()->json([]);
        }

        $productGroups = Supplier::where('name', 'like', "%$search%")
            ->select(['id', 'name'])
            ->limit(10)
            ->get();

        return response()->json($productGroups);
    }

    public function show(Supplier $supplier)
    {
        return response()->json($supplier);
    }
}
