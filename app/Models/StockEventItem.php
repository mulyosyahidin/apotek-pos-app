<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array<int|string, mixed>|null $type_sell_prices Cast by casts().
 */
class StockEventItem extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'stock_event_id',
        'product_id',
        'product_batch_id',
        'product_unit_id',
        'unit',
        'unit_factor',
        'batch_number',
        'expire_date',
        'quantity',
        'note',
        'purchase_price',
        'sell_price',
        'type_sell_prices',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // { customer_type_id: price } for the non-default customer types.
            'type_sell_prices' => 'array',
        ];
    }

    /**
     * @return BelongsTo<StockEvent, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(StockEvent::class, 'stock_event_id');
    }

    /**
     * The batch the line went into (set when a receipt is completed), or the
     * batch a stock out takes from.
     *
     * @return BelongsTo<ProductBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ProductBatch::class, 'product_batch_id');
    }

    /**
     * The package the line is received in; null for the base unit, or when
     * the package was removed from the product since (unit_factor tells).
     *
     * @return BelongsTo<ProductUnit, $this>
     */
    public function package(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class, 'product_unit_id');
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
