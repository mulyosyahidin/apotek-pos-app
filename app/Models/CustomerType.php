<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerType extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'is_default',
        'is_active',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * The default type ("Umum"): its price is products.general_sell_price,
     * and every other type falls back to that price.
     */
    public static function default(): self
    {
        return static::where('is_default', true)->firstOrFail();
    }

    /**
     * The types that get their own price input: the active ones except the
     * default, whose price is general_sell_price.
     *
     * @return Collection<int, CustomerType>
     */
    public static function withOwnPrice(): Collection
    {
        return static::active()
            ->ordered()
            ->where('is_default', false)
            ->get(['id', 'name']);
    }

    /**
     * Only the types the cashier and the product form may offer.
     *
     * @param  Builder<CustomerType>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * The order admins set for dropdowns, then by name.
     *
     * @param  Builder<CustomerType>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('name');
    }

    /**
     * Get the product prices set for this type.
     *
     * @return HasMany<ProductPrice, $this>
     */
    public function productPrices(): HasMany
    {
        return $this->hasMany(ProductPrice::class);
    }

    /**
     * Get the package (kemasan) prices set for this type.
     *
     * @return HasMany<ProductUnitPrice, $this>
     */
    public function productUnitPrices(): HasMany
    {
        return $this->hasMany(ProductUnitPrice::class);
    }

    /**
     * Get the transactions sold with this type.
     *
     * @return HasMany<Transaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }
}
