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

    public function isDraft(): bool
    {
        return $this->status === StockEventStatus::DRAFT->value;
    }

    /**
     * Stock opname counted and waiting for an admin's review.
     */
    public function isInReview(): bool
    {
        return $this->status === StockEventStatus::IN_REVIEW->value;
    }

    /**
     * Not completed or cancelled yet: a draft, or a stock opname in review.
     */
    public function isOpen(): bool
    {
        return $this->isDraft() || $this->isInReview();
    }

    /**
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

    /**
     * The counted batches of a stock opname.
     *
     * @return HasMany<StockOpnameItem, $this>
     */
    public function opnameItems(): HasMany
    {
        return $this->hasMany(StockOpnameItem::class);
    }
}
