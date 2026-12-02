<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductBatch extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'product_id',
        'batch_number',
        'expire_date',
        'stock',
        'purchase_price',
    ];

    /**
     * The order sales take stock in (FEFO): unexpired batches by expiry date,
     * those without a date after them, expired batches last.
     *
     * @param  Builder<ProductBatch>  $query
     */
    public function scopeFefo(Builder $query): void
    {
        $query->orderByRaw('CASE WHEN expire_date < ? THEN 1 ELSE 0 END', [today()->toDateString()])
            ->orderByRaw('expire_date IS NULL')
            ->orderBy('expire_date')
            ->orderBy('id');
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
