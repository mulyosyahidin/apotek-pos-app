<?php

namespace App\Models;

use App\Support\PublicReceiptCode;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\UniqueConstraintViolationException;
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
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'public_code_disabled_at' => 'datetime',
        ];
    }

    /**
     * The code of this sale's online receipt, created if missing. New sales get one
     * when saved and older ones from the migration; this is a safety net.
     */
    public function ensurePublicCode(): string
    {
        if ($this->public_code) {
            return $this->public_code;
        }

        // Codes are random, so a clash with an existing one is possible
        // (if very unlikely); the unique index catches it and we try again.
        for ($attempt = 1; ; $attempt++) {
            try {
                $this->forceFill(['public_code' => PublicReceiptCode::generate()])->saveQuietly();

                return $this->public_code;
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt >= 5) {
                    throw $exception;
                }
            }
        }
    }

    public function hasActivePublicLink(): bool
    {
        return $this->public_code !== null && $this->public_code_disabled_at === null;
    }

    /**
     * Full URL of the online receipt, or null when there is none or an admin
     * turned it off.
     */
    public function publicUrl(): ?string
    {
        if (! $this->hasActivePublicLink()) {
            return null;
        }

        $base = config('receipts.public_url') ?: config('app.url');

        return rtrim((string) $base, '/').'/n/'.$this->public_code;
    }

    /**
     * The URL as printed on receipts: without "https://" or "www.".
     */
    public function publicUrlLabel(): ?string
    {
        $url = $this->publicUrl();

        return $url !== null ? preg_replace('#^https?://(www\.)?#', '', $url) : null;
    }

    /**
     * Receipt number shown to customers: INV-<sale date>-<id, 5 digits>.
     * Built from the id, so it is unique without a column or a counter.
     *
     * @return Attribute<string, never>
     */
    protected function invoiceNumber(): Attribute
    {
        return Attribute::make(
            get: fn () => self::invoiceNumberFor((int) $this->id, $this->date),
        );
    }

    /**
     * The receipt number of a sale from its id and date, for rows read
     * without the model (e.g. the sale lines of the report export).
     */
    public static function invoiceNumberFor(int $id, mixed $date): string
    {
        return 'INV-'.Carbon::parse($date)->format('Ymd').'-'.str_pad((string) $id, 5, '0', STR_PAD_LEFT);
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
