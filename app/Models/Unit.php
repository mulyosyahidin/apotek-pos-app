<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A unit a product is stocked and sold in (satuan), e.g. Botol, Strip, Tube.
 * Every product has exactly one. A sale copies the unit's name into its
 * line, so renaming a unit does not change past receipts.
 */
class Unit extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'is_active',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * Only the units the product form may offer.
     *
     * @param  Builder<Unit>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * The order admins set for dropdowns, then by name.
     *
     * @param  Builder<Unit>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('name');
    }

    /**
     * Get the products in this unit.
     *
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * Get the product packages (kemasan) named after this unit.
     *
     * @return HasMany<ProductUnit, $this>
     */
    public function packages(): HasMany
    {
        return $this->hasMany(ProductUnit::class);
    }
}
