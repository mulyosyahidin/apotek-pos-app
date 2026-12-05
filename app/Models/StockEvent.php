<?php

namespace App\Models;

use App\Enums\StockEventStatus;
use App\Enums\StockEventType;
use App\Enums\StockOutReason;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property array<string, mixed>|null $disposal Cast by casts().
 */
class StockEvent extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'number',
        'type',
        'reason',
        'status',
        'draft_type',
        'user_id',
        'supplier_id',
        'purchase_order_id',
        'reference_number',
        'event_date',
        'note',
        'disposal',
        'completed_at',
        'review_requested_at',
        'review_requested_by',
        'review_note',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'review_requested_at' => 'datetime',
            // Stock out with reason disposal: {method, place, pharmacist_id,
            // pharmacist_name, pharmacist_license, witnesses: [{name, position}]}.
            // The pharmacist is picked from the master data; name and license
            // are copies, as printed on the report.
            'disposal' => 'array',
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
     * Goods receipts and stock outs are per user (each cashier works on their
     * own); a stock opname is one open event for the whole store.
     */
    public static function draftKey(StockEventType $type, int $userId): string
    {
        // Every type must say how its drafts are scoped (a new type fails here).
        return match ($type) {
            StockEventType::RECEIPT, StockEventType::STOCK_OUT => $type->value.':'.$userId,
            // One stock opname at a time for the whole store (sales are held for it).
            StockEventType::STOCK_OPNAME => $type->value,
        };
    }

    /**
     * The reason of a stock out, null while a draft has none yet.
     */
    public function stockOutReason(): ?StockOutReason
    {
        return $this->reason === null ? null : StockOutReason::tryFrom($this->reason);
    }

    /**
     * What a destruction report still lacks before it can be printed: the
     * place, the responsible pharmacist and at least one witness. The
     * destruction itself may be completed without them.
     *
     * @return list<string>
     */
    public function disposalReportMissing(): array
    {
        $disposal = $this->disposal ?? [];
        $missing = [];

        if (blank($disposal['place'] ?? null)) {
            $missing[] = 'tempat pemusnahan';
        }

        if (blank($disposal['pharmacist_name'] ?? null)) {
            $missing[] = 'apoteker penanggung jawab';
        }

        if (! collect($disposal['witnesses'] ?? [])->contains(fn ($witness) => filled($witness['name'] ?? null))) {
            $missing[] = 'saksi';
        }

        return $missing;
    }

    public function isDraft(): bool
    {
        return $this->status === StockEventStatus::DRAFT->value;
    }

    /**
     * Goods receipt or stock out submitted by a cashier, waiting for an
     * admin's approval.
     */
    public function isWaitingApproval(): bool
    {
        return $this->status === StockEventStatus::WAITING_APPROVAL->value;
    }

    /**
     * Stock opname counted and waiting for an admin's review.
     */
    public function isInReview(): bool
    {
        return $this->status === StockEventStatus::IN_REVIEW->value;
    }

    /**
     * Not completed or cancelled yet: a draft, a goods receipt or stock out
     * waiting for approval, or a stock opname in review.
     */
    public function isOpen(): bool
    {
        return $this->isDraft() || $this->isWaitingApproval() || $this->isInReview();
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
     * The purchase order a goods receipt receives the goods of.
     *
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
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
