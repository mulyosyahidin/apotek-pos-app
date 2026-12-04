<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One batch counted in a stock opname (see the stock_opname_items migration).
 */
class StockOpnameItem extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'stock_event_id',
        'product_id',
        'product_batch_id',
        'is_new_batch',
        'batch_number',
        'expire_date',
        'purchase_price',
        'system_stock',
        'counted_stock',
        'note',
        'counted_at',
        'counted_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_new_batch' => 'boolean',
            'counted_at' => 'datetime',
        ];
    }

    public function isCounted(): bool
    {
        return $this->counted_stock !== null;
    }

    /**
     * counted - system, or null while the line is not counted yet.
     */
    public function difference(): ?int
    {
        return $this->isCounted() ? (int) $this->counted_stock - (int) $this->system_stock : null;
    }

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

    /**
     * @return BelongsTo<ProductBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ProductBatch::class, 'product_batch_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function counter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counted_by');
    }
}
