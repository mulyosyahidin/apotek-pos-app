<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A line of a purchase order: one product, in a package or its base unit.
 * quantity and purchase_price are per the line's unit; unit_factor base
 * units make one.
 */
class PurchaseOrderItem extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'purchase_order_id',
        'product_id',
        'product_unit_id',
        'unit',
        'unit_factor',
        'quantity',
        'purchase_price',
        'note',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_factor' => 'integer',
            'quantity' => 'integer',
        ];
    }

    /**
     * The quantity in the product's base unit.
     */
    public function baseQuantity(): int
    {
        return $this->quantity * $this->unit_factor;
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /**
     * The package ordered in; null for the base unit, or when the package was
     * removed from the product since (unit_factor tells).
     *
     * @return BelongsTo<ProductUnit, $this>
     */
    public function package(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class, 'product_unit_id');
    }
}
