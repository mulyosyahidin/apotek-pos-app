<?php

namespace App\Http\Controllers;

use App\Enums\ProductStatus;
use App\Enums\ProductType;
use App\Enums\StockTransactionType;
use App\Enums\UserRole;
use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Models\CustomerType;
use App\Models\DrugCategory;
use App\Models\DrugClass;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\ProductStockHistory;
use App\Models\ProductUnit;
use App\Models\ProductUnitPrice;
use App\Models\Shelf;
use App\Models\Supplier;
use App\Models\Unit;
use App\Services\BaseUnitSplitService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
        $drugClasses = DrugClass::ordered()->get(['id', 'name', 'is_active']);
        $drugCategories = DrugCategory::ordered()->get(['id', 'name', 'is_active']);
        $drugClass = $this->optionFilter(request('drug_class'), $drugClasses);
        $drugCategory = $this->optionFilter(request('drug_category'), $drugCategories);
        $shelves = Shelf::ordered()->get(['id', 'name', 'is_active']);
        $shelf = $this->optionFilter(request('shelf'), $shelves);
        $suppliers = Supplier::orderBy('name')->orderBy('id')->get(['id', 'name']);
        $status = in_array($status, ProductStatus::values(), true) ? $status : null;
        $stock = in_array($stock, ['available', 'empty'], true) ? $stock : null;
        $expiry = in_array($expiry, ['expired', 'today', 'soon', 'none'], true) ? $expiry : null;
        $supplierId = filter_var($supplier, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $supplier = $supplier === 'none' ? 'none' : ($supplierId && $suppliers->contains('id', $supplierId) ? (string) $supplierId : null);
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
            ->when($drugClass, fn ($query) => $this->filterDrugDetail($query, 'drug_class_id', $drugClass))
            ->when($drugCategory, fn ($query) => $this->filterDrugDetail($query, 'drug_category_id', $drugCategory))
            ->when($shelf, fn ($query) => $shelf === 'none'
                ? $query->whereDoesntHave('shelves')
                : $query->whereHas('shelves', fn ($q) => $q->whereKey($shelf)))
            ->with([
                'productGroup',
                'supplier',
                'prices',
                'unit:id,name',
                // To spell the stock out in packages, e.g. "6 Box, 5 Strip".
                'packages' => fn ($query) => $query->where('is_active', true)->with('unit:id,name'),
            ])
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
            'filters' => ['status' => $status, 'stock' => $stock, 'expiry' => $expiry, 'supplier' => $supplier, 'drug_class' => $drugClass, 'drug_category' => $drugCategory, 'shelf' => $shelf],
            'statuses' => ProductStatus::labels(),
            'suppliers' => $suppliers,
            'drugClasses' => $drugClasses,
            'drugCategories' => $drugCategories,
            'shelves' => $shelves,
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

        return Inertia::render('Products/Create', [
            'suppliers' => $suppliers,
            ...$this->drugDetailOptions(),
            'units' => $this->unitOptions(),
            'shelves' => $this->shelfOptions(),
            'productTypes' => $productTypes,
            'productStatuses' => $productStatuses,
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
            $product = Product::create($request->except('prices', 'shelf_ids', 'packages'));

            $this->syncPrices($product, $request, $customerTypes);
            $this->syncShelves($product, $request);
            $this->syncPackages($product, $request, $customerTypes);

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
    public function show(Product $product, BaseUnitSplitService $splitter)
    {
        $product->load([
            'supplier',
            'productGroup',
            'unit',
            'packages.unit',
            'packages.prices',
            'shelves:id,name',
            'drugClass',
            'drugCategory',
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
            // E.g. "6 Box, 5 Strip"; null without packages.
            'stockBreakdown' => $product->stockBreakdown(),
            // For splitting the base unit: the active units the product does
            // not use yet, and the open events that block it.
            'splitUnits' => $isAdmin
                ? Unit::active()->ordered()
                    ->whereKeyNot($product->unit_id)
                    ->whereNotIn('id', $product->packages->pluck('unit_id'))
                    ->get(['id', 'name'])
                : [],
            'openEvents' => $isAdmin ? $splitter->openEventNumbers($product) : [],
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
        $product->load('supplier', 'productGroup', 'unit', 'shelves:id', 'packages.prices', 'drugClass', 'drugCategory', 'prices');
        // With more than one batch, batch number, expiry and purchase price are
        // managed per batch (stock events) and are read-only in the form.
        $product->loadCount('batches');

        $suppliers = Supplier::all();
        $productTypes = ProductType::array();
        $productStatuses = ProductStatus::labels();

        return Inertia::render('Products/Edit', [
            'product' => $product,
            'suppliers' => $suppliers,
            ...$this->drugDetailOptions($product),
            'units' => $this->unitOptions($product),
            'shelves' => $this->shelfOptions($product),
            'productTypes' => $productTypes,
            'productStatuses' => $productStatuses,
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
        $data = $request->except('prices', 'shelf_ids', 'packages', 'stock', 'original_stock');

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
            $this->syncShelves($locked, $request);
            $this->syncPackages($locked, $request, $customerTypes);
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
     * A product list filter on a master data option (drug class, drug
     * category, shelf): an id among the options, "none", or null when the
     * value is missing or unknown.
     *
     * @param  Collection<int, DrugClass>|Collection<int, DrugCategory>|Collection<int, Shelf>  $options
     */
    private function optionFilter(mixed $value, Collection $options): ?string
    {
        if ($value === 'none') {
            return 'none';
        }

        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $id && $options->contains('id', $id) ? (string) $id : null;
    }

    /**
     * Products with the given drug class or category; "none" lists the drugs
     * that still need one.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Product>  $query
     * @return \Illuminate\Database\Eloquent\Builder<Product>
     */
    private function filterDrugDetail($query, string $column, string $value)
    {
        return $value === 'none'
            ? $query->whereNull($column)->where('type', ProductType::OBAT->value)
            : $query->where($column, $value);
    }

    /**
     * The drug classes and categories the product form offers: the active
     * ones, plus the product's own if it has been deactivated since.
     *
     * @return array{drugClasses: Collection<int, DrugClass>, drugCategories: Collection<int, DrugCategory>}
     */
    private function drugDetailOptions(?Product $product = null): array
    {
        $options = fn (string $model, ?int $currentId) => $model::query()
            ->where(fn ($query) => $query->where('is_active', true)->when($currentId, fn ($q) => $q->orWhere('id', $currentId)))
            ->ordered()
            ->get(['id', 'name', 'is_active']);

        return [
            'drugClasses' => $options(DrugClass::class, $product?->drug_class_id),
            'drugCategories' => $options(DrugCategory::class, $product?->drug_category_id),
        ];
    }

    /**
     * The units the product form offers for its base unit and packages: the
     * active ones, plus those the product uses if deactivated since.
     *
     * @return Collection<int, Unit>
     */
    private function unitOptions(?Product $product = null): Collection
    {
        $currentIds = $product
            ? $product->packages()->pluck('unit_id')->push($product->unit_id)->all()
            : [];

        return Unit::query()
            ->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', $currentIds))
            ->ordered()
            ->get(['id', 'name', 'is_active']);
    }

    /**
     * The shelves the product form offers: the active ones, plus those the
     * product is on if deactivated since.
     *
     * @return Collection<int, Shelf>
     */
    private function shelfOptions(?Product $product = null): Collection
    {
        $currentIds = $product?->shelves->pluck('id')->all() ?? [];

        return Shelf::query()
            ->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', $currentIds))
            ->ordered()
            ->get(['id', 'name', 'is_active']);
    }

    /**
     * Put the product on the shelves sent by the form. Nothing changes when
     * the request has no shelf_ids field, so a client that does not know
     * about shelves cannot clear them.
     */
    private function syncShelves(Product $product, Request $request): void
    {
        if (! $request->exists('shelf_ids')) {
            return;
        }

        $product->shelves()->sync($request->input('shelf_ids') ?? []);
    }

    /**
     * Make the product's prices match the rows sent by the form (see
     * syncTypePrices). Nothing changes when the request has no prices field
     * at all, so a client that does not know about prices cannot wipe them.
     *
     * @param  Collection<int, CustomerType>  $customerTypes
     */
    private function syncPrices(Product $product, Request $request, Collection $customerTypes): void
    {
        if (! $request->exists('prices')) {
            return;
        }

        $this->syncTypePrices($product->prices(), $request->input('prices') ?? [], $customerTypes);
    }

    /**
     * Make the product's packages (kemasan) match the rows sent by the form:
     * a row with an id updates that package, one without creates it, and a
     * package without a row is removed. Past sales keep their own copy of the
     * unit and its content, so removing a package changes no history.
     *
     * Nothing changes when the request has no packages field at all.
     *
     * @param  Collection<int, CustomerType>  $customerTypes
     */
    private function syncPackages(Product $product, Request $request, Collection $customerTypes): void
    {
        if (! $request->exists('packages')) {
            return;
        }

        $rows = collect($request->input('packages') ?? []);
        $kept = $rows->pluck('id')->filter()->map(fn ($id) => (int) $id)->all();

        $product->packages()->whereNotIn('id', $kept)->delete();

        foreach ($rows as $row) {
            $attributes = [
                'unit_id' => $row['unit_id'],
                'factor' => $row['factor'],
                'general_sell_price' => $row['general_sell_price'],
                'is_active' => (bool) $row['is_active'],
            ];

            if (filled($row['id'] ?? null)) {
                $package = $product->packages()->whereKey($row['id'])->firstOrFail();
                $package->update($attributes);
            } else {
                $package = $product->packages()->create($attributes);
            }

            $this->syncTypePrices($package->prices(), $row['prices'] ?? [], $customerTypes);
        }
    }

    /**
     * Make a list of customer type prices match the form rows, for the active
     * non-default types: a row is created or updated, a type without a row
     * loses its price and falls back to the general price. Prices of
     * inactive types are kept for when the type is activated again.
     *
     * @param  HasMany<ProductPrice, Product>|HasMany<ProductUnitPrice, ProductUnit>  $prices
     * @param  array<int, array{customer_type_id: int|string, price: int|string|float}>  $rows
     * @param  Collection<int, CustomerType>  $customerTypes
     */
    private function syncTypePrices(HasMany $prices, array $rows, Collection $customerTypes): void
    {
        $rows = collect($rows)->keyBy('customer_type_id');

        foreach ($customerTypes as $customerType) {
            $row = $rows->get($customerType->id);

            if ($row === null) {
                (clone $prices)->where('customer_type_id', $customerType->id)->delete();

                continue;
            }

            (clone $prices)->updateOrCreate(
                ['customer_type_id' => $customerType->id],
                ['price' => $row['price']],
            );
        }
    }
}
