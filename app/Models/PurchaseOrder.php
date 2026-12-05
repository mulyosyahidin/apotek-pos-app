<?php

namespace App\Models;

use App\Enums\PurchaseOrderStatus;
use App\Enums\StockEventType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A purchase order (Pemesanan / Surat Pesanan) to one supplier. It does not
 * change stock; the goods come in through a goods receipt.
 *
 * @property PurchaseOrderStatus $status Cast by casts().
 * @property Carbon $order_date Cast by casts().
 * @property Carbon|null $review_requested_at Cast by casts().
 * @property Carbon|null $ordered_at Cast by casts().
 * @property Carbon|null $closed_at Cast by casts().
 * @property Carbon|null $completed_at Cast by casts().
 * @property Carbon|null $cancelled_at Cast by casts().
 */
class PurchaseOrder extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'number',
        'sequence',
        'sequence_period',
        'status',
        'draft_key',
        'supplier_id',
        'user_id',
        'order_date',
        'note',
        'review_requested_at',
        'review_requested_by',
        'review_note',
        'ordered_at',
        'ordered_by',
        'pharmacist_id',
        'pharmacist_name',
        'pharmacist_license',
        'closed_at',
        'closed_by',
        'close_note',
        'completed_at',
        'cancelled_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PurchaseOrderStatus::class,
            'sequence' => 'integer',
            'order_date' => 'date',
            'review_requested_at' => 'datetime',
            'ordered_at' => 'datetime',
            'closed_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * The draft_key that keeps a supplier to one order being put together.
     */
    public static function draftKey(int $supplierId): string
    {
        return 'supplier:'.$supplierId;
    }

    /**
     * The number, or a stand-in for a draft that has none yet.
     */
    public function displayNumber(): string
    {
        return $this->number ?? 'Draft PO #'.$this->id;
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    /**
     * Who started the order.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Who submitted the order for approval.
     *
     * @return BelongsTo<User, $this>
     */
    public function reviewRequester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'review_requested_by');
    }

    /**
     * The admin who marked it ordered.
     *
     * @return BelongsTo<User, $this>
     */
    public function orderer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ordered_by');
    }

    /**
     * The pharmacist who signs the order letter (name and license are copies).
     *
     * @return BelongsTo<Pharmacist, $this>
     */
    public function pharmacist(): BelongsTo
    {
        return $this->belongsTo(Pharmacist::class);
    }

    /**
     * The admin who closed it.
     *
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * The goods receipts that receive this order's goods.
     *
     * @return HasMany<StockEvent, $this>
     */
    public function receipts(): HasMany
    {
        return $this->hasMany(StockEvent::class)->where('type', StockEventType::RECEIPT->value);
    }

    /**
     * @return HasMany<PurchaseOrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }
}
