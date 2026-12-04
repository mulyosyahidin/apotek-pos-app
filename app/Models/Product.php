<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;

    /** The most stock a product may hold, counted in its base unit. */
    public const MAX_STOCK = 1_000_000;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'supplier_id',
        'product_group_id',
        'drug_class_id',
        'drug_category_id',
        'batch_number',
        'pbf_number',
        'barcode_content',
        'name',
        'stock',
        'unit_id',
        'type',
        'expire_date',
        'status',
        'purchase_price',
        'general_sell_price',
    ];

    protected static function booted(): void
    {
        // A new product starts with one batch holding its initial stock, so
        // stock always lives in product_batches (see ProductStockService).
        static::created(function (Product $product) {
            $product->batches()->create([
                'batch_number' => $product->batch_number,
                'expire_date' => $product->expire_date,
                'stock' => $product->stock ?? 0,
                'purchase_price' => $product->purchase_price ?? 0,
            ]);
        });

        // The main supplier is always one of the product's suppliers.
        static::saved(function (Product $product) {
            if ($product->supplier_id && ($product->wasRecentlyCreated || $product->wasChanged('supplier_id'))) {
                $product->suppliers()->syncWithoutDetaching([$product->supplier_id]);
            }
        });
    }

    /**
     * All suppliers the product comes from: the main one (supplier_id) and
     * those of completed goods receipts, with the last receipt date.
     *
     * @return BelongsToMany<Supplier, $this>
     */
    public function suppliers(): BelongsToMany
    {
        return $this->belongsToMany(Supplier::class)
            ->withPivot('last_received_at')
            ->withTimestamps();
    }

    /**
     * Get the stock batches of the Product
     *
     * @return HasMany<ProductBatch, $this>
     */
    public function batches(): HasMany
    {
        return $this->hasMany(ProductBatch::class);
    }

    /**
     * Get the supplier that owns the Product
     *
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * Get the product group that owns the Product
     *
     * @return BelongsTo<ProductGroup, $this>
     */
    public function productGroup(): BelongsTo
    {
        return $this->belongsTo(ProductGroup::class);
    }

    /**
     * Get the drug class (golongan obat) of the Product, if set
     *
     * @return BelongsTo<DrugClass, $this>
     */
    public function drugClass(): BelongsTo
    {
        return $this->belongsTo(DrugClass::class);
    }

    /**
     * Get the drug category (kategori obat) of the Product, if set
     *
     * @return BelongsTo<DrugCategory, $this>
     */
    public function drugCategory(): BelongsTo
    {
        return $this->belongsTo(DrugCategory::class);
    }

    /**
     * Get the unit (satuan) the Product is stocked and sold in
     *
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * Get the packages (kemasan) of the Product, smallest first. The Product's
     * own unit is its base unit and is not one of them.
     *
     * @return HasMany<ProductUnit, $this>
     */
    public function packages(): HasMany
    {
        return $this->hasMany(ProductUnit::class)->orderBy('factor');
    }

    /**
     * The stock written out in packages, largest first, e.g. "6 Box, 5 Strip,
     * 3 Tablet"; null when the product has no active package. Load unit and
     * packages.unit first.
     */
    /**
     * The active packages as the pages show them, largest first, e.g.
     * [['unit' => 'Box', 'factor' => 100], ['unit' => 'Strip', 'factor' => 10]].
     * Needs packages.unit loaded.
     *
     * @return list<array{unit: string, factor: int}>
     */
    public function packageList(): array
    {
        return $this->packages
            ->where('is_active', true)
            ->sortByDesc('factor')
            ->map(fn (ProductUnit $package) => ['unit' => $package->unit->name, 'factor' => (int) $package->factor])
            ->values()
            ->all();
    }

    public function stockBreakdown(): ?string
    {
        $packages = $this->packages->where('is_active', true)->sortByDesc('factor');

        if ($packages->isEmpty()) {
            return null;
        }

        $left = (int) $this->stock;
        $parts = [];

        foreach ($packages as $package) {
            $count = intdiv($left, $package->factor);

            if ($count > 0) {
                $parts[] = $count.' '.$package->unit->name;
                $left -= $count * $package->factor;
            }
        }

        if ($left > 0 || $parts === []) {
            $parts[] = $left.' '.$this->unit->name;
        }

        return implode(', ', $parts);
    }

    /**
     * Get the shelves (etalase) the Product is displayed on, in their set order
     *
     * @return BelongsToMany<Shelf, $this>
     */
    public function shelves(): BelongsToMany
    {
        return $this->belongsToMany(Shelf::class)
            ->orderBy('shelves.sort_order')
            ->orderBy('shelves.name');
    }

    /**
     * Get all of the stock histories for the Product
     *
     * @return HasMany<ProductStockHistory, $this>
     */
    public function stockHistories(): HasMany
    {
        return $this->hasMany(ProductStockHistory::class);
    }

    /**
     * Get the sell prices for non-default customer types
     *
     * @return HasMany<ProductPrice, $this>
     */
    public function prices(): HasMany
    {
        return $this->hasMany(ProductPrice::class);
    }

    /**
     * The sell price for a customer type. The default type uses
     * general_sell_price; any other type uses its own price, or falls back
     * to general_sell_price when the product has none for that type.
     *
     * Load the prices relation first (e.g. with(['prices'])) when calling
     * this for many products, to avoid one query per product.
     *
     * @return numeric-string|int|float The raw decimal value from the database driver
     */
    public function sellPriceFor(CustomerType $customerType): string|int|float
    {
        if ($customerType->is_default) {
            return $this->general_sell_price;
        }

        return $this->prices->firstWhere('customer_type_id', $customerType->id)->price
            ?? $this->general_sell_price;
    }
}
