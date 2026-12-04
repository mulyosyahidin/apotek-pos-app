<?php

namespace App\Http\Controllers;

use App\Enums\ProductGroupCategory;
use App\Enums\ProductGroupStatus;
use App\Http\Requests\ProductGroup\StoreProductGroupRequest;
use App\Http\Requests\ProductGroup\UpdateProductGroupRequest;
use App\Models\ProductGroup;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ProductGroupController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $searchQuery = request('search');
        $perPage = $this->perPage();
        $category = request('category');
        $status = request('status');
        $categories = ProductGroupCategory::values();
        $statuses = ProductGroupStatus::values();
        $category = in_array($category, [...$categories, 'none'], true) ? $category : null;
        $status = in_array($status, $statuses, true) ? $status : null;

        $productGroups = ProductGroup::when($searchQuery, function ($query, $searchQuery) {
            return $query->where('name', 'LIKE', '%'.$searchQuery.'%');
        })
            ->when($category, fn ($query) => $query->where('category', $category === 'none' ? null : $category))
            ->when($status, fn ($query) => $query->where('status', $status))
            ->orderBy('id')
            ->paginate($perPage);

        return Inertia::render('ProductGroups/Index', [
            'items' => $productGroups->items(),
            'meta' => [
                'current_page' => $productGroups->currentPage(),
                'total_pages' => $productGroups->lastPage(),
                'per_page' => $productGroups->perPage(),
                'total_items' => $productGroups->total(),
            ],
            'success' => session('success'),
            'searchQuery' => $searchQuery,
            'filters' => ['category' => $category, 'status' => $status],
            'categories' => $categories,
            'statuses' => $statuses,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $categories = ProductGroupCategory::array();

        return Inertia::render('ProductGroups/Create', [
            'categories' => $categories,
            'success' => session('success'),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreProductGroupRequest $request)
    {
        ProductGroup::create($request->validated());

        return redirect()->back()->with('success', 'Berhasil menambah data grup produk');
    }

    /**
     * Display the specified resource.
     */
    public function show(ProductGroup $productGroup)
    {
        $products = $productGroup->products()
            ->orderBy('name')
            ->orderBy('id')
            ->with('unit:id,name')
            ->paginate(10, ['id', 'name', 'status', 'stock', 'unit_id', 'general_sell_price'])
            ->through(fn ($product) => [...$product->only(['id', 'name', 'status', 'stock', 'general_sell_price']), 'unit' => $product->unit->name]);

        return Inertia::render('ProductGroups/Show', [
            'productGroup' => $productGroup->only('id', 'name', 'category', 'status'),
            'products' => $products,
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(ProductGroup $productGroup)
    {
        $categories = ProductGroupCategory::array();

        return Inertia::render('ProductGroups/Edit', [
            'productGroup' => $productGroup,
            'categories' => $categories,
            'success' => session('success'),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateProductGroupRequest $request, ProductGroup $productGroup)
    {
        $productGroup->update($request->validated());

        return redirect()->back()->with('success', 'Berhasil memperbarui data grup produk');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, ProductGroup $productGroup)
    {
        $productGroup->delete();

        $redirect = $request->boolean('from_detail')
            ? redirect()->route('product-groups.index')
            : redirect()->back();

        return $redirect->with('success', 'Berhasil menghapus data grup produk');
    }
}
