<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Transaction_item extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'transaction_id',
        'product_id',
        'price',
        'quantity',
        'unit',
    ];

    /**
     * Indicates if the model should be timestamped.
     *
     * @var bool
     */
    public $timestamps = false;

    /**
     * Get the transaction that owns the Transaction_item
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * The batches this line was taken from
     *
     * @return HasMany<TransactionItemBatch, $this>
     */
    public function batches(): HasMany
    {
        return $this->hasMany(TransactionItemBatch::class, 'transaction_item_id');
    }

    /**
     * Get sub-total attribute
     */
    public function subTotal(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $this->price * $this->quantity,
        );
    }
}
