<?php

namespace App\Services;

use App\Enums\ExpiryGroup;
use App\Models\ProductBatch;
use App\Models\Supplier;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Batches with stock that are expired or close to their return deadline: the
 * expiry date minus the days the supplier needs to accept a return.
 *
 * A batch's supplier is the one of its latest completed goods receipt, else
 * the product's main supplier. Deleted suppliers and products are left out.
 */
class ExpiryMonitor
{
    /** Default return deadline until an admin sets another (ExpirySettings). */
    public const DEFAULT_RETURN_DAYS = 90;

    public const MAX_RETURN_DAYS = 365;

    /** A deadline this many days away or less is "return now". */
    public const RETURN_DUE_DAYS = 30;

    /** Deadlines further away than this are not listed. */
    public const UPCOMING_DAYS = 90;

    public function __construct(private readonly ExpirySettings $settings) {}

    /**
     * Every listed batch, most urgent first.
     *
     * @return Collection<int, covariant array<string, mixed>>
     */
    public function batches(bool $onlyNotFollowedUp = false): Collection
    {
        $today = CarbonImmutable::today();
        $defaultDays = $this->settings->defaultReturnDays();
        $maxDays = max($defaultDays, (int) Supplier::max('return_days_before_expiry'));
        $horizon = $today->addDays(self::UPCOMING_DAYS + $maxDays);

        $batches = $this->stockedBatches()
            ->join('units', 'units.id', '=', 'products.unit_id')
            ->where('product_batches.expire_date', '<=', $horizon->toDateString())
            ->when($onlyNotFollowedUp, fn ($query) => $query->whereNull('product_batches.return_status'))
            ->select([
                'product_batches.*',
                'products.name as product_name',
                'units.name as product_unit',
                'products.supplier_id as main_supplier_id',
            ])
            ->selectSub(
                DB::table('stock_event_items')
                    ->join('stock_events', 'stock_events.id', '=', 'stock_event_items.stock_event_id')
                    ->whereColumn('stock_event_items.product_batch_id', 'product_batches.id')
                    ->where('stock_events.status', 'completed')
                    ->whereNotNull('stock_events.supplier_id')
                    ->orderByDesc('stock_events.event_date')
                    ->orderByDesc('stock_events.id')
                    ->limit(1)
                    ->select('stock_events.supplier_id'),
                'receipt_supplier_id',
            )
            ->get();

        $suppliers = Supplier::whereIn('id', $batches->pluck('receipt_supplier_id')->merge($batches->pluck('main_supplier_id'))->filter()->unique())
            ->get(['id', 'name', 'phone_number', 'return_days_before_expiry'])
            ->keyBy('id');

        $order = array_flip(ExpiryGroup::values());

        return $batches
            ->map(function (ProductBatch $batch) use ($suppliers, $today, $defaultDays) {
                $supplier = $suppliers->get($batch->getAttribute('receipt_supplier_id'))
                    ?? $suppliers->get($batch->getAttribute('main_supplier_id'));
                $returnDays = (int) ($supplier->return_days_before_expiry ?? $defaultDays);
                $expiry = CarbonImmutable::parse($batch->expire_date)->startOfDay();
                $deadline = $expiry->subDays($returnDays);
                $daysToExpiry = (int) round($today->diffInDays($expiry));
                $daysToDeadline = (int) round($today->diffInDays($deadline));

                $group = match (true) {
                    $daysToExpiry < 0 => ExpiryGroup::EXPIRED,
                    $daysToDeadline < 0 => ExpiryGroup::RETURN_PASSED,
                    $daysToDeadline <= self::RETURN_DUE_DAYS => ExpiryGroup::RETURN_DUE,
                    $daysToDeadline <= self::UPCOMING_DAYS => ExpiryGroup::UPCOMING,
                    default => null,
                };

                if ($group === null) {
                    return null;
                }

                return [
                    'id' => $batch->id,
                    'product_id' => $batch->product_id,
                    'product_name' => $batch->getAttribute('product_name'),
                    'unit' => $batch->getAttribute('product_unit'),
                    'batch_number' => $batch->batch_number,
                    'expire_date' => $expiry->toDateString(),
                    'days_to_expiry' => $daysToExpiry,
                    'return_deadline' => $deadline->toDateString(),
                    'days_to_deadline' => $daysToDeadline,
                    'return_days' => $returnDays,
                    'group' => $group->value,
                    'stock' => (int) $batch->stock,
                    'purchase_price' => (float) $batch->purchase_price,
                    'value' => (int) $batch->stock * (float) $batch->purchase_price,
                    'supplier' => $supplier?->only(['id', 'name', 'phone_number']),
                    'return_status' => $batch->return_status,
                    'return_note' => $batch->return_note,
                    'return_updated_at' => $batch->return_updated_at,
                ];
            })
            ->filter()
            ->sortBy([
                fn (array $a, array $b) => $order[$a['group']] <=> $order[$b['group']],
                fn (array $a, array $b) => $a['return_deadline'] <=> $b['return_deadline'],
                fn (array $a, array $b) => strcasecmp($a['product_name'], $b['product_name']),
                fn (array $a, array $b) => $a['id'] <=> $b['id'],
            ])
            ->values();
    }

    /**
     * Batches waiting for a follow-up, shown next to the menu item.
     */
    public function attentionCount(): int
    {
        return $this->batches(onlyNotFollowedUp: true)
            ->filter(fn (array $batch) => ExpiryGroup::from($batch['group'])->needsAction())
            ->count();
    }

    /**
     * Batches with stock but no expiry date cannot be monitored.
     */
    public function undatedCount(): int
    {
        return $this->stockedBatches()->whereNull('product_batches.expire_date')->count();
    }

    /**
     * @return Builder<ProductBatch>
     */
    private function stockedBatches(): Builder
    {
        return ProductBatch::query()
            ->join('products', 'products.id', '=', 'product_batches.product_id')
            ->whereNull('products.deleted_at')
            ->where('product_batches.stock', '>', 0);
    }
}
