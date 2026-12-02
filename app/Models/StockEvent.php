<?php

namespace App\Models;

use App\Enums\StockEventStatus;
use App\Enums\StockEventType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockEvent extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'number',
        'type',
        'status',
        'draft_type',
        'user_id',
        'supplier_id',
        'reference_number',
        'event_date',
        'note',
        'completed_at',
        'review_requested_at',
        'review_requested_by',
        'review_note',
    ];

    protected function casts(): array
    {
        return [
            'review_requested_at' => 'datetime',
        ];
    }

    /**
     * The next number for a type on a date: PREFIX-YYYYMMDD-NNN, the running
     * number restarting at 001 each day.
     */
    public static function nextNumber(StockEventType $type, ?CarbonInterface $date = null): string
    {
        $stem = $type->prefix().'-'.($date ?? now())->format('Ymd').'-';

        $last = static::where('number', 'like', $stem.'%')->max('number');
        $sequence = $last ? ((int) substr($last, strlen($stem))) + 1 : 1;

        return $stem.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
    }

    /**
     * The draft_type value that keeps a user to one open event of a type.
     * Goods receipts are per user (each cashier works on their own); other
     * types allow one open event for the whole store.
     */
    public static function draftKey(StockEventType $type, int $userId): string
    {
        // Every type must say how its drafts are scoped (a new type fails here).
        return match ($type) {
            StockEventType::RECEIPT => $type->value.':'.$userId,
        };
    }

    public function isDraft(): bool
    {
        return $this->status === StockEventStatus::DRAFT->value;
    }

    /**
     * Goods receipt submitted by a cashier, waiting for an admin's approval.
     */
    public function isWaitingApproval(): bool
    {
        return $this->status === StockEventStatus::WAITING_APPROVAL->value;
    }

    /**
     * Not completed or cancelled yet.
     */
    public function isOpen(): bool
    {
        return $this->isDraft() || $this->isWaitingApproval();
    }

    /**
     * Who submitted the event for review or approval.
     *
     * @return BelongsTo<User, $this>
     */
    public function reviewRequester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'review_requested_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    /**
     * @return HasMany<StockEventItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(StockEventItem::class);
    }
}
