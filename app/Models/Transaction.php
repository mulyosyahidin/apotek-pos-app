<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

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
        'paid_amount',
        'change_amount',
        'payment_type',
        'customer_type_id',
        'customer_type_name',
    ];

    /**
     * @var list<string>
     */
    protected $appends = ['invoice_number'];

    /**
     * Receipt number shown to customers: INV-<sale date>-<id, 5 digits>.
     * Built from the id, so it is unique without a column or a counter.
     *
     * @return Attribute<string, never>
     */
    protected function invoiceNumber(): Attribute
    {
        return Attribute::make(
            get: fn () => 'INV-'.Carbon::parse($this->date)->format('Ymd').'-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT),
        );
    }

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
