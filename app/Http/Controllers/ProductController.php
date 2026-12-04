<?php

namespace App\Http\Controllers;

use App\Enums\ProductStatus;
use App\Enums\ProductType;
use App\Enums\ProductUnit;
use App\Enums\StockTransactionType;
use App\Enums\UserRole;
use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Models\CustomerType;
use App\Models\DrugClass;
use App\Models\Product;
use App\Models\ProductStockHistory;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ProductController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $searchQuery = request('search');
        $perPage = $this->perPage();
        $status = request('status');
        $stock = request('stock');
        $expiry = request('expiry');
        $supplier = request('supplier');
        $drugClass = request('drug_class');
        $drugClasses = DrugClass::ordered()->get(['id', 'name', 'is_active']);
        $suppliers = Supplier::orderBy('name')->orderBy('id')->get(['id', 'name']);
        $status = in_array($status, ProductStatus::values(), true) ? $status : null;
        $stock = in_array($stock, ['available', 'empty'], true) ? $stock : null;
        $expiry = in_array($expiry, ['expired', 'today', 'soon', 'none'], true) ? $expiry : null;
        $supplierId = filter_var($supplier, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $supplier = $supplier === 'none' ? 'none' : ($supplierId && $suppliers->contains('id', $supplierId) ? (string) $supplierId : null);
        $drugClassId = filter_var($drugClass, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $drugClass = $drugClass === 'none' ? 'none' : ($drugClassId && $drugClasses->contains('id', $drugClassId) ? (string) $drugClassId : null);
        $today = today();

        $products = Product::when($searchQuery, function ($query, $searchQuery) {
            return $query->where('name', 'LIKE', '%'.$searchQuery.'%');
        })
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($stock, fn ($query) => $query->where('stock', $stock === 'available' ? '>' : '<=', 0))
            ->when($expiry, fn ($query) => match ($expiry) {
                'expired' => $query->where('expire_date', '<', $today->toDateString()),
                'today' => $query->whereDate('expire_date', $today),
                'soon' => $query
                    ->where('expire_date', '>=', $today->copy()->addDay()->toDateString())
                    ->where('expire_date', '<', $today->copy()->addDays(31)->toDateString()),
                'none' => $query->whereNull('expire_date'),
                default => $query,
            })
            // A product matches a supplier that is its main one or one it was received from.
            ->when($supplier, fn ($query) => $supplier === 'none'
                ? $query->whereDoesntHave('supplier')->whereDoesntHave('suppliers')
                : $query->whereHas('suppliers', fn ($q) => $q->whereKey($supplier)))
            // "none" lists the drugs that still need a class.
            ->when($drugClass, fn ($query) => $drugClass === 'none'
                ? $query->whereNull('drug_class_id')->where('type', ProductType::OBAT->value)
                : $query->where('drug_class_id', $drugClass))
            ->with('productGroup', 'supplier', 'prices')
            ->orderBy('id')
            ->paginate($perPage);

        // The purchase price is for admins only; keep it out of the page data.
        if (request()->user()->role !== UserRole::ADMIN) {
            $products->getCollection()->each->makeHidden('purchase_price');
        }

        return Inertia::render('Products/Index', [
            'items' => $products->items(),
            'meta' => [
                'current_page' => $products->currentPage(),
                'total_pages' => $products->lastPage(),
                'per_page' => $products->perPage(),
                'total_items' => $products->total(),
            ],
            'success' => session('success'),
            'searchQuery' => $searchQuery,
            'filters' => ['status' => $status, 'stock' => $stock, 'expiry' => $expiry, 'supplier' => $supplier, 'drug_class' => $drugClass],
            'statuses' => ProductStatus::labels(),
            'suppliers' => $suppliers,
            'drugClasses' => $drugClasses,
            'customerTypes' => CustomerType::withOwnPrice(),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $suppliers = Supplier::all();
        $productTypes = ProductType::array();
        $productStatuses = ProductStatus::labels();
        $productUnits = ProductUnit::array();

        return Inertia::render('Products/Create', [
            'suppliers' => $suppliers,
            'drugClasses' => DrugClass::active()->ordered()->get(['id', 'name', 'is_active']),
            'productTypes' => $productTypes,
            'productStatuses' => $productStatuses,
            'productUnits' => $productUnits,
            'customerTypes' => CustomerType::withOwnPrice(),
            'success' => session('success'),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreProductRequest $request)
    {
        $customerTypes = $request->priceCustomerTypes();

        DB::transaction(function () use ($request, $customerTypes) {
            // The initial stock goes into the product's first batch (Product::booted).
            // It is allowed for pharmacies that start using the app with stock on
            // hand; afterwards stock only changes through sales and stock events.
            $product = Product::create($request->except('prices'));

            $this->syncPrices($product, $request, $customerTypes);

            if ((int) $product->stock > 0) {
                ProductStockHistory::create([
                    'user_id' => $request->user()->id,
                    'product_id' => $product->id,
                    'transaction_type' => StockTransactionType::PRODUCT_CREATION->value,
                    'stock_before' => 0,
                    'stock_after' => $product->stock,
                    'stock_change' => $product->stock,
                    'description' => 'Stok awal produk baru oleh '.$request->user()->name,
                ]);
            }
        });

        return redirect()->back()->with('success', 'Berhasil menambah data produk');
    }

    /**
     * Display the specified resource.
     */
    public function show(Product $product)
    {
        $product->load([
            'supplier',
            'productGroup',
            'drugClass',
            'prices',
            'suppliers' => fn ($query) => $query->orderByPivot('last_received_at', 'desc')->orderBy('name'),
        ]);
        $isAdmin = request()->user()->role === UserRole::ADMIN;

        // The purchase price is for admins only; keep it out of the page data.
        if (! $isAdmin) {
            $product->makeHidden('purchase_price');
        }

        // Optional filter on the history type; unknown values are ignored.
        $stockType = request('stock_type');
        if (! in_array($stockType, StockTransactionType::values(), true)) {
            $stockType = null;
        }

        $stockHistories = $isAdmin
            ? $product->stockHistories()
                ->with('user')
                ->when($stockType, fn ($query) => $query->where('transaction_type', $stockType))
                ->latest()
                ->paginate(10, ['*'], 'stock_page')
            : null;

        // Batches that still hold stock, in the order sales take them (FEFO).
        $batches = $product->batches()
            ->where('stock', '>', 0)
            ->fefo()
            ->get(['id', 'batch_number', 'expire_date', 'stock', 'purchase_price', 'created_at']);

        if (! $isAdmin) {
            $batches->each->makeHidden('purchase_price');
        }

        return Inertia::render('Products/Show', [
            'product' => $product,
            'batches' => $batches,
            'stockHistories' => $stockHistories ? [
                'items' => $stockHistories->items(),
                'meta' => [
                    'current_page' => $stockHistories->currentPage(),
                    'total_pages' => $stockHistories->lastPage(),
                    'per_page' => $stockHistories->perPage(),
                    'total_items' => $stockHistories->total(),
                ],
            ] : null,
            'customerTypes' => CustomerType::withOwnPrice(),
            'stockType' => $stockType,
            'stockTypes' => [
                StockTransactionType::SALE->value => 'Penjualan',
                StockTransactionType::STOCK_UPDATE->value => 'Update stok',
                StockTransactionType::PRODUCT_CREATION->value => 'Produk baru',
            ],
            'success' => session('success'),
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Product $product)
    {
        $product->load('supplier', 'productGroup', 'drugClass', 'prices');
        // With more than one batch, batch number, expiry and purchase price are
        // managed per batch (stock events) and are read-only in the form.
        $product->loadCount('batches');

        $suppliers = Supplier::all();
        $productTypes = ProductType::array();
        $productStatuses = ProductStatus::labels();
        $productUnits = ProductUnit::array();

        // The active classes, plus the product's own one if it has been deactivated since.
        $drugClasses = DrugClass::query()
            ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $product->drug_class_id))
            ->ordered()
            ->get(['id', 'name', 'is_active']);

        return Inertia::render('Products/Edit', [
            'product' => $product,
            'suppliers' => $suppliers,
            'drugClasses' => $drugClasses,
            'productTypes' => $productTypes,
            'productStatuses' => $productStatuses,
            'productUnits' => $productUnits,
            'customerTypes' => CustomerType::withOwnPrice(),
            'success' => session('success'),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateProductRequest $request, Product $product)
    {
        $customerTypes = $request->priceCustomerTypes();

        // Stock is not editable here: it only changes through sales and stock events.
        $data = $request->except('prices', 'stock', 'original_stock');

        $data['supplier_id'] = $data['supplier_id'] ?? $product->supplier_id;
        $data['product_group_id'] = $data['product_group_id'] ?? $product->product_group_id;

        DB::transaction(function () use ($request, $product, $data, $customerTypes) {
            // Lock the row so a sale cannot change the product while we save it.
            $locked = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();

            // With a single batch, the batch fields of the form belong to that batch.
            // With several batches they are managed per batch (stock events), so the
            // product keeps the values derived from its batches.
            $batches = $locked->batches()->lockForUpdate()->get();

            if ($batches->count() === 1) {
                $batches->first()->update([
                    'batch_number' => $data['batch_number'],
                    'expire_date' => $data['expire_date'] ?? null,
                    'purchase_price' => $data['purchase_price'],
                ]);
            } else {
                unset($data['batch_number'], $data['expire_date'], $data['purchase_price']);
            }

            $locked->update($data);

            $this->syncPrices($locked, $request, $customerTypes);
        });

        \Cache::forget('product-'.$product->id);

        return redirect()->back()->with('success', 'Berhasil memperbarui data produk');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Product $product)
    {
        $product->delete();

        return redirect()->route('products.index')->with('success', 'Berhasil menghapus produk');
    }

    /**
     * Make the product's prices match the rows sent by the form, for the
     * active non-default types: a row is created or updated, a type without
     * a row loses its price and falls back to the general price. Prices of
     * inactive types are kept for when the type is activated again.
     *
     * Nothing changes when the request has no prices field at all, so a
     * client that does not know about prices cannot wipe them.
     *
     * @param  Collection<int, CustomerType>  $customerTypes
     */
    private function syncPrices(Product $product, Request $request, Collection $customerTypes): void
    {
        if (! $request->exists('prices')) {
            return;
        }

        $rows = collect($request->input('prices') ?? [])->keyBy('customer_type_id');

        foreach ($customerTypes as $customerType) {
            $row = $rows->get($customerType->id);

            if ($row === null) {
                $product->prices()->where('customer_type_id', $customerType->id)->delete();

                continue;
            }

            $product->prices()->updateOrCreate(
                ['customer_type_id' => $customerType->id],
                ['price' => $row['price']],
            );
        }
    }
}
