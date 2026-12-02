<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockEventItem extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'stock_event_id',
        'product_id',
        'batch_number',
        'expire_date',
        'quantity',
        'purchase_price',
        'sell_price',
    ];

    /**
     * @return BelongsTo<StockEvent, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(StockEvent::class, 'stock_event_id');
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
