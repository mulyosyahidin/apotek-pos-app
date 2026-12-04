<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A package of a product (kemasan): another unit holding a whole number of
 * the product's base units, with its own sell prices. E.g. for a product sold
 * per Tablet: Strip = 10, Box = 100. Stock is always counted in base units.
 */
class ProductUnit extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'product_id',
        'unit_id',
        'factor',
        'general_sell_price',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'factor' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Only the packages that may be sold or received.
     *
     * @param  Builder<ProductUnit>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Get the product of the package.
     *
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Get the unit the package is named after.
     *
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * Get the package's sell prices for non-default customer types.
     *
     * @return HasMany<ProductUnitPrice, $this>
     */
    public function prices(): HasMany
    {
        return $this->hasMany(ProductUnitPrice::class);
    }

    /**
     * The package's sell price for a customer type: the type's own price,
     * else the package's general price. Load prices first.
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
