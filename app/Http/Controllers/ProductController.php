<?php

namespace App\Http\Controllers;

use App\Enums\ProductStatus;
use App\Enums\ProductType;
use App\Enums\ProductUnit;
use App\Enums\StockTransactionType;
use App\Enums\UserRole;
use App\Models\CustomerType;
use App\Models\Product;
use App\Models\Product_stock_history;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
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
            'filters' => ['status' => $status, 'stock' => $stock, 'expiry' => $expiry, 'supplier' => $supplier],
            'statuses' => ProductStatus::labels(),
            'suppliers' => $suppliers,
            'customerTypes' => $this->priceCustomerTypes(),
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
            'productTypes' => $productTypes,
            'productStatuses' => $productStatuses,
            'productUnits' => $productUnits,
            'customerTypes' => $this->priceCustomerTypes(),
            'success' => session('success'),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $customerTypes = $this->priceCustomerTypes();

        $request->validate([
            'batch_number' => 'required|string|max:20|unique:products,batch_number',
            'pbf_number' => 'required|string|max:64|unique:products,pbf_number',
            'barcode_content' => 'nullable|string|max:64|unique:products,barcode_content',
            'name' => 'nullable|string|max:64',
            'stock' => 'required|integer|min:0',
            'unit' => 'required|string|in:'.implode(',', \App\Enums\ProductUnit::values()),
            'type' => 'required|string|in:'.implode(',', \App\Enums\ProductType::values()),
            'expire_date' => 'nullable|date|after:today',
            'status' => 'required|string|in:'.implode(',', \App\Enums\ProductStatus::values()),
            'purchase_price' => 'required|numeric|min:0',
            'general_sell_price' => 'required|numeric|gt:0',
            ...$this->priceRules($customerTypes),
            'supplier_id' => 'required|exists:suppliers,id,deleted_at,NULL',
            'product_group_id' => 'required|exists:product_groups,id,deleted_at,NULL',
        ], [
            'batch_number.required' => 'Batch number tidak boleh kosong',
            'batch_number.string' => 'Batch number harus berupa teks',
            'batch_number.max' => 'Batch number maksimal 20 karakter',
            'batch_number.unique' => 'Batch number sudah digunakan',

            'pbf_number.required' => 'Nomor PBF tidak boleh kosong',
            'pbf_number.string' => 'Nomor PBF harus berupa teks',
            'pbf_number.max' => 'Nomor PBF maksimal 64 karakter',
            'pbf_number.unique' => 'Nomor PBF sudah digunakan produk lain, gunakan PBF yang unik / berbeda',

            'barcode_content.string' => 'Isi barcode harus berupa teks',
            'barcode_content.max' => 'Isi barcode maksimal 64 karakter',
            'barcode_content.unique' => 'Isi barcode sudah digunakan, gunakan isi barcode yang unik / berbeda',

            'name.string' => 'Nama produk harus berupa teks',
            'name.max' => 'Nama produk maksimal 64 karakter',

            'stock.required' => 'Stok tidak boleh kosong',
            'stock.integer' => 'Stok harus berupa angka bulat',
            'stock.min' => 'Stok minimal 0',

            'unit.required' => 'Satuan produk tidak boleh kosong',
            'unit.string' => 'Satuan produk harus berupa teks',
            'unit.in' => 'Satuan produk tidak valid',

            'type.required' => 'Tipe produk tidak boleh kosong',
            'type.string' => 'Tipe produk harus berupa teks',
            'type.in' => 'Tipe produk tidak valid',

            'expire_date.date' => 'Tanggal kedaluwarsa harus berupa tanggal yang valid',
            'expire_date.after' => 'Tanggal kedaluwarsa harus setelah hari ini',

            'status.required' => 'Status tidak boleh kosong',
            'status.string' => 'Status harus berupa teks',
            'status.in' => 'Status tidak valid',

            'purchase_price.required' => 'Harga beli tidak boleh kosong',
            'purchase_price.numeric' => 'Harga beli harus berupa angka',
            'purchase_price.min' => 'Harga beli minimal 0',

            'general_sell_price.required' => 'Harga jual umum tidak boleh kosong',
            'general_sell_price.numeric' => 'Harga jual umum harus berupa angka',
            'general_sell_price.gt' => 'Harga jual umum harus lebih dari 0',

            ...$this->priceMessages(),

            'supplier_id.required' => 'Supplier tidak boleh kosong',
            'supplier_id.exists' => 'Supplier tidak ditemukan di database',

            'product_group_id.required' => 'Grup produk tidak boleh kosong',
            'product_group_id.exists' => 'Grup produk tidak ditemukan di database',
        ]);

        DB::transaction(function () use ($request, $customerTypes) {
            // The initial stock goes into the product's first batch (Product::booted).
            // It is allowed for pharmacies that start using the app with stock on
            // hand; afterwards stock only changes through sales and stock events.
            $product = Product::create($request->except('prices'));

            $this->syncPrices($product, $request, $customerTypes);

            if ((int) $product->stock > 0) {
                Product_stock_history::create([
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
            'customerTypes' => $this->priceCustomerTypes(),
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
        $product->load('supplier', 'productGroup', 'prices');
        // With more than one batch, batch number, expiry and purchase price are
        // managed per batch (stock events) and are read-only in the form.
        $product->loadCount('batches');

        $suppliers = Supplier::all();
        $productTypes = ProductType::array();
        $productStatuses = ProductStatus::labels();
        $productUnits = ProductUnit::array();

        return Inertia::render('Products/Edit', [
            'product' => $product,
            'suppliers' => $suppliers,
            'productTypes' => $productTypes,
            'productStatuses' => $productStatuses,
            'productUnits' => $productUnits,
            'customerTypes' => $this->priceCustomerTypes(),
            'success' => session('success'),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Product $product)
    {
        $customerTypes = $this->priceCustomerTypes();

        $request->validate([
            // The stored batch number comes from the latest goods receipt, which may
            // be longer than 20 characters or shared with another product; an
            // unchanged value is accepted so the product can still be edited.
            'batch_number' => [
                'required',
                'string',
                'max:32',
                Rule::when($request->input('batch_number') !== $product->batch_number, 'unique:products,batch_number,'.$product->id),
            ],
            'pbf_number' => 'required|string|max:64|unique:products,pbf_number,'.$product->id,
            'barcode_content' => 'nullable|string|max:64|unique:products,barcode_content,'.$product->id,
            'name' => 'nullable|string|max:64',
            'unit' => 'required|string|in:'.implode(',', \App\Enums\ProductUnit::values()),
            'type' => 'required|string|in:'.implode(',', \App\Enums\ProductType::values()),
            // An unchanged expiry date is accepted even if it has passed, so expired
            // products can still be edited (e.g. deactivated); a new date must be in the future.
            'expire_date' => [
                'nullable',
                'date',
                Rule::when($request->input('expire_date') !== $product->expire_date, 'after:today'),
            ],
            'status' => 'required|string|in:'.implode(',', \App\Enums\ProductStatus::values()),
            'purchase_price' => 'required|numeric|min:0',
            'general_sell_price' => 'required|numeric|gt:0',
            ...$this->priceRules($customerTypes),
            'supplier_id' => 'nullable|exists:suppliers,id',
            'product_group_id' => 'nullable|exists:product_groups,id',
        ], [
            'batch_number.required' => 'Batch number tidak boleh kosong',
            'batch_number.string' => 'Batch number harus berupa teks',
            'batch_number.max' => 'Batch number maksimal 32 karakter',
            'batch_number.unique' => 'Batch number sudah digunakan',

            'pbf_number.required' => 'Nomor PBF tidak boleh kosong',
            'pbf_number.string' => 'Nomor PBF harus berupa teks',
            'pbf_number.max' => 'Nomor PBF maksimal 64 karakter',
            'pbf_number.unique' => 'Nomor PBF sudah digunakan produk lain, gunakan PBF yang unik / berbeda',

            'barcode_content.string' => 'Isi barcode harus berupa teks',
            'barcode_content.max' => 'Isi barcode maksimal 64 karakter',
            'barcode_content.unique' => 'Isi barcode sudah digunakan produk lain, gunakan isi barcode yang unik / berbeda',

            'name.string' => 'Nama produk harus berupa teks',
            'name.max' => 'Nama produk maksimal 64 karakter',

            'unit.required' => 'Satuan produk tidak boleh kosong',
            'unit.string' => 'Satuan produk harus berupa teks',
            'unit.in' => 'Satuan produk tidak valid',

            'type.required' => 'Tipe produk tidak boleh kosong',
            'type.string' => 'Tipe produk harus berupa teks',
            'type.in' => 'Tipe produk tidak valid',

            'expire_date.date' => 'Tanggal kedaluwarsa harus berupa tanggal yang valid',
            'expire_date.after' => 'Tanggal kedaluwarsa harus setelah hari ini',

            'status.required' => 'Status tidak boleh kosong',
            'status.string' => 'Status harus berupa teks',
            'status.in' => 'Status tidak valid',

            'purchase_price.required' => 'Harga beli tidak boleh kosong',
            'purchase_price.numeric' => 'Harga beli harus berupa angka',
            'purchase_price.min' => 'Harga beli minimal 0',

            'general_sell_price.required' => 'Harga jual umum tidak boleh kosong',
            'general_sell_price.numeric' => 'Harga jual umum harus berupa angka',
            'general_sell_price.gt' => 'Harga jual umum harus lebih dari 0',

            ...$this->priceMessages(),

            'supplier_id.exists' => 'Supplier tidak ditemukan',
            'product_group_id.exists' => 'Grup produk tidak ditemukan',
        ]);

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
     * The customer types that get their own price input: the active ones
     * except the default, whose price is general_sell_price.
     *
     * @return Collection<int, CustomerType>
     */
    private function priceCustomerTypes(): Collection
    {
        return CustomerType::active()
            ->ordered()
            ->where('is_default', false)
            ->get(['id', 'name']);
    }

    /**
     * prices is a list of rows { customer_type_id, price } from the dynamic
     * price form: one row per customer type that has its own price. A type
     * without a row is sold at the general price.
     *
     * @param  Collection<int, CustomerType>  $customerTypes
     * @return array<string, mixed>
     */
    private function priceRules(Collection $customerTypes): array
    {
        return [
            'prices' => 'nullable|array',
            'prices.*.customer_type_id' => ['required', 'integer', 'distinct', Rule::in($customerTypes->pluck('id')->all())],
            // A sell price of 0 would give the product away, so it is refused.
            'prices.*.price' => 'required|numeric|gt:0',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function priceMessages(): array
    {
        return [
            'prices.array' => 'Format harga jual tidak valid',
            'prices.*.customer_type_id.required' => 'Pilih tipe pembeli',
            'prices.*.customer_type_id.integer' => 'Tipe pembeli tidak valid',
            'prices.*.customer_type_id.distinct' => 'Tipe pembeli ini sudah dipilih di baris lain',
            'prices.*.customer_type_id.in' => 'Tipe pembeli tidak dikenal atau sudah nonaktif. Muat ulang halaman lalu isi harga lagi.',
            'prices.*.price.required' => 'Harga tidak boleh kosong',
            'prices.*.price.numeric' => 'Harga harus berupa angka',
            'prices.*.price.gt' => 'Harga harus lebih dari 0',
        ];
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
