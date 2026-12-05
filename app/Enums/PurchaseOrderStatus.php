<?php

namespace App\Enums;

use App\Traits\EnumToArray;

/**
 * Where a purchase order (Pemesanan) is:
 * draft → waiting_approval (a cashier submitted it) → ordered (an admin sent
 * the order letter) → partially_received → completed; closed by an admin when
 * the rest will not come; cancelled while nothing was received.
 */
enum PurchaseOrderStatus: string
{
    use EnumToArray;

    case DRAFT = 'draft';
    case WAITING_APPROVAL = 'waiting_approval';
    case ORDERED = 'ordered';
    case PARTIALLY_RECEIVED = 'partially_received';
    case COMPLETED = 'completed';
    case CLOSED = 'closed';
    case CANCELLED = 'cancelled';

    public static function labels(): array
    {
        return [
            self::DRAFT->value => 'Draft',
            self::WAITING_APPROVAL->value => 'Menunggu Persetujuan',
            self::ORDERED->value => 'Dipesan',
            self::PARTIALLY_RECEIVED->value => 'Diterima Sebagian',
            self::COMPLETED->value => 'Selesai',
            self::CLOSED->value => 'Ditutup',
            self::CANCELLED->value => 'Dibatalkan',
        ];
    }

    public function label(): string
    {
        return self::labels()[$this->value];
    }

    /**
     * Still being put together: one per supplier at a time.
     */
    public function isDraft(): bool
    {
        return in_array($this, [self::DRAFT, self::WAITING_APPROVAL], true);
    }

    /**
     * Sent to the supplier and still waiting for (the rest of) the goods.
     */
    public function isAwaitingGoods(): bool
    {
        return in_array($this, [self::ORDERED, self::PARTIALLY_RECEIVED], true);
    }

    /**
     * Not completed, closed or cancelled yet.
     */
    public function isOpen(): bool
    {
        return $this->isDraft() || $this->isAwaitingGoods();
    }

    /**
     * The statuses of open orders, for queries.
     *
     * @return list<string>
     */
    public static function openValues(): array
    {
        return array_values(array_map(
            fn (self $status) => $status->value,
            array_filter(self::cases(), fn (self $status) => $status->isOpen()),
        ));
    }
}
