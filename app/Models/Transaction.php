<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Transaction extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'date',
        'customer_name',
        'customer_phone_number',
        'total_price',
        'total_items',
        'payment_type',
        'customer_type',
        'customer_type_id',
        'customer_type_name',
    ];

    /**
     * Get the customer type the sale was made with. Show customer_type_name
     * on receipts and reports: it is the name at the time of the sale.
     *
     * @return BelongsTo<CustomerType, $this>
     */
    public function customerType(): BelongsTo
    {
        return $this->belongsTo(CustomerType::class);
    }

    /**
     * Get the cashier that owns the Transaction
     *
     * @return BelongsTo<User, $this>
     */
    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Get all the items for the Transaction
     *
     * @return HasMany<Transaction_item, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(Transaction_item::class);
    }
}
