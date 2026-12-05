<?php

namespace App\Http\Controllers;

use App\Enums\PurchaseOrderStatus;
use App\Enums\StockEventStatus;
use App\Enums\StockEventType;
use App\Enums\UserRole;
use App\Http\Concerns\GuardsStockReceipt;
use App\Http\Requests\StockEvent\CompleteStockEventRequest;
use App\Http\Requests\StockEvent\StockEventItemRequest;
use App\Http\Requests\StockEvent\StoreStockEventItemRequest;
use App\Http\Requests\StockEvent\StoreStockEventRequest;
use App\Http\Requests\StockEvent\UpdateStockEventItemRequest;
use App\Http\Requests\StockEvent\UpdateStockEventRequest;
use App\Models\CustomerType;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\PurchaseOrder;
use App\Models\StockEvent;
use App\Models\StockEventItem;
use App\Services\ProductSearchData;
use App\Services\PurchaseOrderProgress;
use App\Services\StockEventService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Goods receipts. Cashiers and admins enter receipts; a cashier enters no
 * prices and submits the receipt, then an admin fills in the purchase prices
 * (prefilled with the latest ones) and approves it, which adds the stock.
 * An admin can also complete their own draft directly.
 *
 * A cashier only sees and opens their own receipts; an admin sees all. Each
 * user has at most one open receipt (draft or waiting for approval).
 *
 * Other event types (stock opname) have their own controller, so every
 * action here refuses an event of another type.
 */
class StockEventController extends Controller
{
    use GuardsStockReceipt;

    public function __construct(private PurchaseOrderProgress $orderProgress) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $isAdmin = $user->role === UserRole::ADMIN;

        $searchQuery = trim((string) request('search'));
        $status = request('status');
        $status = in_array($status, StockEventStatus::values(), true) ? $status : null;
        $startDate = $this->dateParam(request('start_date'));
        $endDate = $this->dateParam(request('end_date'));

        $events = StockEvent::where('type', StockEventType::RECEIPT->value)
            ->with(['user:id,name', 'supplier:id,name', 'purchaseOrder:id,number'])
            // A cashier only sees their own receipts.
            ->when(! $isAdmin, fn ($query) => $query->where('user_id', $user->id))
            ->withCount('items')
            ->when($searchQuery !== '', function ($query) use ($searchQuery) {
                $like = '%'.$searchQuery.'%';

                $query->where(function ($query) use ($like) {
                    $query->where('number', 'LIKE', $like)
                        ->orWhere('reference_number', 'LIKE', $like)
                        ->orWhereHas('purchaseOrder', fn ($q) => $q->where('number', 'LIKE', $like))
                        ->orWhere('note', 'LIKE', $like)
                        ->orWhereHas('supplier', fn ($q) => $q->where('name', 'LIKE', $like))
                        ->orWhereHas('user', fn ($q) => $q->where('name', 'LIKE', $like))
                        ->orWhereHas('items', fn ($q) => $q
                            ->where('batch_number', 'LIKE', $like)
                            ->orWhereHas('product', fn ($q) => $q->where('name', 'LIKE', $like)));
                });
            })
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($startDate, fn ($query) => $query->whereDate('event_date', '>=', $startDate))
            ->when($endDate, fn ($query) => $query->whereDate('event_date', '<=', $endDate))
            ->latest('id')
            ->paginate($this->perPage());

        return Inertia::render('StockEvents/Index', [
            'items' => $events->items(),
            'meta' => [
                'current_page' => $events->currentPage(),
                'total_pages' => $events->lastPage(),
                'per_page' => $events->perPage(),
                'total_items' => $events->total(),
            ],
            'filters' => [
                'search' => $searchQuery !== '' ? $searchQuery : null,
                'status' => $status,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'types' => [StockEventType::RECEIPT->value => StockEventType::labels()[StockEventType::RECEIPT->value]],
            // "In review" is for stock opname only.
            'statuses' => array_diff_key(StockEventStatus::labels(), [StockEventStatus::IN_REVIEW->value => true]),
            // This user's open receipt (a draft or waiting for approval), if any.
            'drafts' => StockEvent::where('draft_type', StockEvent::draftKey(StockEventType::RECEIPT, $user->id))
                ->pluck('status', 'type'),
            'success' => session('success'),
        ]);
    }

    /**
     * A Y-m-d date from the query string, or null when missing or invalid.
     */
    private function dateParam(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        [$year, $month, $day] = array_map('intval', explode('-', $value));

        return checkdate($month, $day, $year) ? $value : null;
    }

    /**
     * Start a draft of the given type, or open the one that already exists
     * (there is at most one draft per type).
     */
    public function store(StoreStockEventRequest $request): RedirectResponse
    {
        $type = $request->validated()['type'];

        // One open receipt per user: start one, or open this user's.
        $draftKey = StockEvent::draftKey(StockEventType::from($type), $request->user()->id);
        $draft = StockEvent::where('draft_type', $draftKey)->first();

        if (! $draft) {
            try {
                $draft = StockEvent::create([
                    'number' => StockEvent::nextNumber(StockEventType::from($type)),
                    'type' => $type,
                    'status' => StockEventStatus::DRAFT->value,
                    'draft_type' => $draftKey,
                    'user_id' => $request->user()->id,
                    'event_date' => today(),
                ]);
            } catch (UniqueConstraintViolationException $e) {
                // Someone else started the draft at the same moment.
                $draft = StockEvent::where('draft_type', $draftKey)->first() ?? throw $e;
            }
        }

        return redirect()->route('stock-events.show', $draft);
    }

    public function show(Request $request, StockEvent $stockEvent): Response
    {
        $this->ensureVisible($stockEvent, $request);

        $stockEvent->load(['user:id,name', 'supplier:id,name', 'reviewRequester:id,name', 'purchaseOrder.supplier:id,name', 'items.product:id,name,unit_id,status,purchase_price,general_sell_price,stock', 'items.product.unit:id,name', 'items.product.prices', 'items.product.packages.unit:id,name', 'items.package.unit:id,name']);
        $isAdmin = $request->user()->role === UserRole::ADMIN;
        // The types an admin can give a new sell price besides the general one.
        $customerTypes = $isAdmin ? $this->priceCustomerTypes() : collect();
        $canEdit = $stockEvent->isDraft() || ($stockEvent->isWaitingApproval() && $isAdmin);
        $order = $this->orderData($stockEvent, $isAdmin, $canEdit);

        $event = $stockEvent->only([
            'id', 'number', 'type', 'status', 'supplier_id', 'purchase_order_id', 'reference_number', 'event_date', 'note',
            'completed_at', 'review_requested_at',
        ]) + [
            'user' => $stockEvent->user?->only(['id', 'name']),
            'supplier' => $stockEvent->supplier?->only(['id', 'name']),
            'review_requester' => $stockEvent->reviewRequester?->name,
            'items' => $stockEvent->items->map(fn (StockEventItem $item) => $this->itemData($item, $isAdmin, $customerTypes, $stockEvent->isOpen())
                + ['order_flag' => $order ? $this->orderFlag($item, $order) : null])->values(),
            'purchase_order' => $order ? array_diff_key($order, ['totals' => true]) : null,
        ];

        return Inertia::render('StockEvents/Show', [
            'event' => $event,
            'isAdmin' => $isAdmin,
            'customerTypes' => $customerTypes->map->only(['id', 'name'])->values(),
            'typeLabel' => StockEventType::labels()[$stockEvent->type] ?? $stockEvent->type,
            // The orders the receipt may receive: those waiting for goods.
            'orderOptions' => $canEdit ? $this->orderOptions($stockEvent) : [],
            'statuses' => StockEventStatus::labels(),
            'success' => session('success'),
        ]);
    }

    /**
     * The purchase order the receipt receives, with each of its lines: what
     * was ordered, received by completed receipts, in this receipt and still
     * to come (base units). While the receipt can be changed, a line carries
     * its product as the product picker gets it, to receive it in one click.
     *
     * @return array<string, mixed>|null
     */
    private function orderData(StockEvent $event, bool $isAdmin, bool $canEdit): ?array
    {
        $order = $event->purchaseOrder;

        if (! $order) {
            return null;
        }

        $lines = $this->orderProgress->lines($order, $event);
        $customerTypes = $canEdit ? ProductSearchData::customerTypes() : collect();
        $products = $canEdit
            ? Product::with(ProductSearchData::relations())
                ->whereIn('id', $lines->pluck('item.product_id'))
                ->get(['id', 'name', 'unit_id', 'status', 'general_sell_price', 'purchase_price', 'stock', 'expire_date'])
                ->keyBy('id')
            : collect();

        return [
            'id' => $order->id,
            'number' => $order->displayNumber(),
            'status' => $order->status->value,
            'status_label' => $order->status->label(),
            'awaiting_goods' => $order->status->isAwaitingGoods(),
            'supplier' => $order->supplier?->name,
            'lines' => $lines->map(fn (array $line) => [
                'id' => $line['item']->id,
                'product_id' => $line['item']->product_id,
                'product_name' => $line['item']->product?->name,
                'base_unit' => $line['item']->product?->unit?->name,
                'product_unit_id' => $line['item']->product_unit_id,
                'unit' => $line['item']->unit,
                'unit_factor' => $line['item']->unit_factor,
                'quantity' => $line['item']->quantity,
                'ordered' => $line['ordered'],
                'received' => $line['received'],
                'in_receipt' => $line['in_receipt'],
                'remaining' => $line['remaining'],
                ...($isAdmin ? ['purchase_price' => $line['item']->purchase_price] : []),
                'product' => ($product = $products->get($line['item']->product_id))
                    ? ProductSearchData::make($product, $customerTypes, $isAdmin)
                    : null,
            ])->values(),
            // product_id => [ordered, received + in this receipt], for the line flags.
            'totals' => $lines->mapWithKeys(fn (array $line) => [
                $line['item']->product_id => [$line['ordered'], $line['received'] + $line['in_receipt']],
            ])->all(),
        ];
    }

    /**
     * How a receipt line stands against its order: "outside" when the order
     * has no line of the product, "over" when the product comes in more than
     * was ordered (this receipt and the completed ones together), else null.
     *
     * @param  array<string, mixed>  $order
     */
    private function orderFlag(StockEventItem $item, array $order): ?string
    {
        $totals = $order['totals'][$item->product_id] ?? null;

        if ($totals === null) {
            return 'outside';
        }

        return $totals[1] > $totals[0] ? 'over' : null;
    }

    /**
     * The orders waiting for goods, and the receipt's own order whatever its
     * status, newest first.
     *
     * @return list<array{id: int, number: string, supplier_id: int, supplier: string|null, status: string, order_date: string}>
     */
    private function orderOptions(StockEvent $event): array
    {
        return PurchaseOrder::query()
            ->with('supplier:id,name')
            ->where(fn ($query) => $query
                ->whereIn('status', [PurchaseOrderStatus::ORDERED->value, PurchaseOrderStatus::PARTIALLY_RECEIVED->value])
                ->when($event->purchase_order_id, fn ($query, $id) => $query->orWhere('id', $id)))
            ->latest('id')
            ->get()
            ->map(fn (PurchaseOrder $order) => [
                'id' => $order->id,
                'number' => $order->displayNumber(),
                'supplier_id' => $order->supplier_id,
                'supplier' => $order->supplier?->name,
                'status' => $order->status->label(),
                'order_date' => $order->order_date->toDateString(),
            ])
            ->values()
            ->all();
    }

    /**
     * One line for the page. Prices are for admins only: a cashier gets
     * neither the line's prices nor the product's.
     *
     * @param  Collection<int, CustomerType>  $customerTypes
     * @return array<string, mixed>
     */
    private function itemData(StockEventItem $item, bool $isAdmin, Collection $customerTypes, bool $open): array
    {
        $product = $item->product;
        // While open, a line counts with its package as it is now; once
        // completed, with the copy saved then.
        $package = $open ? $item->package : null;
        $factor = $package ? (int) $package->factor : (int) $item->unit_factor;

        $data = $item->only(['id', 'product_id', 'product_unit_id', 'batch_number', 'expire_date', 'quantity']) + [
            'unit' => $package?->unit->name ?? $item->unit ?? $product?->unit->name,
            'unit_factor' => $factor,
            // A package removed from the product since the line was added.
            'missing_package' => $open && $item->product_unit_id === null && $item->unit_factor > 1,
            'product' => $product ? [...$product->only(['id', 'name', 'status', 'stock']), 'unit' => $product->unit->name] : null,
            // The units the line may be changed to: the active packages, plus its own.
            'packages' => $open && $product
                ? $product->packages
                    ->filter(fn (ProductUnit $option) => $option->is_active || $option->id === $item->product_unit_id)
                    ->map(fn (ProductUnit $option) => ['id' => $option->id, 'unit' => $option->unit->name, 'factor' => $option->factor])
                    ->values()
                : [],
        ];

        if (! $isAdmin) {
            return $data;
        }

        return $data + [
            'purchase_price' => $item->purchase_price,
            'sell_price' => $item->sell_price,
            'type_sell_prices' => (object) ($item->type_sell_prices ?? []),
            // Prefills the price an approving admin enters: the latest
            // price per base unit, times the units the line's unit holds.
            'last_purchase_price' => $product ? round((float) $product->purchase_price * $factor, 2) : null,
            'base_purchase_price' => $product?->purchase_price,
            'current_sell_price' => $product?->general_sell_price,
            // { customer_type_id: price } the cashier charges now, with the
            // fallback to the general price applied.
            'current_type_sell_prices' => (object) ($product
                ? $customerTypes->mapWithKeys(fn (CustomerType $type) => [$type->id => $product->sellPriceFor($type)])->all()
                : []),
            // { customer_type_id: price } of the types with a price of their
            // own; a type left out follows the general price, a new one too.
            'own_type_sell_prices' => (object) ($product?->prices->pluck('price', 'customer_type_id')->all() ?? []),
        ];
    }

    /**
     * Save the header (supplier, invoice number, date, note) of a draft.
     */
    public function update(UpdateStockEventRequest $request, StockEvent $stockEvent): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($stockEvent, $request, $data) {
            $event = $this->lockEditable($stockEvent, $request);

            // Receiving an order: the goods come from its supplier. Another
            // order than the current one must still be waiting for goods.
            if (! empty($data['purchase_order_id'])) {
                $order = PurchaseOrder::findOrFail($data['purchase_order_id']);

                if ($order->id !== $event->purchase_order_id && ! $order->status->isAwaitingGoods()) {
                    throw ValidationException::withMessages(['purchase_order_id' => 'Pemesanan '.$order->displayNumber().' tidak sedang menunggu barang.']);
                }

                $data['supplier_id'] = $order->supplier_id;
            }

            $event->update($data);
        });

        return redirect()->back()->with('success', 'Data penerimaan disimpan');
    }

    public function storeItem(StoreStockEventItemRequest $request, StockEvent $stockEvent): RedirectResponse
    {
        $data = $this->itemInput($request, $stockEvent);

        DB::transaction(fn () => $this->lockEditable($stockEvent, $request)->items()->create($data));

        return redirect()->back()->with('success', 'Barang ditambahkan');
    }

    /**
     * Change a line of a draft. The product stays; delete the line to use another.
     */
    public function updateItem(UpdateStockEventItemRequest $request, StockEvent $stockEvent, StockEventItem $item): RedirectResponse
    {
        $data = $this->itemInput($request, $stockEvent, product: $item->product_id, ignore: $item);

        DB::transaction(function () use ($request, $stockEvent, $item, $data) {
            $this->lockEditable($stockEvent, $request);
            $item->update($data);
        });

        return redirect()->back()->with('success', 'Barang diperbarui');
    }

    /**
     * The validated line as it is saved; a second line with the same product,
     * batch and expiry is refused.
     *
     * @return array<string, mixed>
     */
    private function itemInput(StockEventItemRequest $request, StockEvent $stockEvent, ?int $product = null, ?StockEventItem $ignore = null): array
    {
        $isAdmin = $request->user()->role === UserRole::ADMIN;
        $data = $request->validated();

        $data['expire_date'] = $data['expire_date'] ?? null;

        if ($isAdmin) {
            $data['sell_price'] = $data['sell_price'] ?? null;
            $data['type_sell_prices'] = $this->typeSellPrices($data['type_sell_prices'] ?? []);
        }
        $productId = $data['product_id'] ?? $product;

        $data += $this->lineUnit($data['product_unit_id'] ?? null, (int) $productId, $ignore);

        if ((int) $data['quantity'] * $data['unit_factor'] > Product::MAX_STOCK) {
            throw ValidationException::withMessages([
                'quantity' => 'Jumlah maksimal '.number_format(intdiv(Product::MAX_STOCK, $data['unit_factor']), 0, ',', '.').' '.$data['unit'].'.',
            ]);
        }

        $duplicate = $stockEvent->items()
            ->where('product_id', $productId)
            ->where('batch_number', $data['batch_number'])
            ->when($ignore, fn ($query) => $query->whereKeyNot($ignore->id))
            ->when(
                $data['expire_date'] === null,
                fn ($query) => $query->whereNull('expire_date'),
                fn ($query) => $query->where('expire_date', $data['expire_date']),
            )
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'batch_number' => 'Produk dengan nomor batch dan tanggal kedaluwarsa ini sudah ada di daftar.',
            ]);
        }

        return $data;
    }

    /**
     * The unit a line is received in, as saved on it: a package of the
     * product (active, or the line's own one kept as it is), or the base unit
     * when none is chosen.
     *
     * @return array{product_unit_id: int|null, unit: string|null, unit_factor: int}
     *
     * @throws ValidationException
     */
    private function lineUnit(?int $packageId, int $productId, ?StockEventItem $line): array
    {
        if ($packageId === null) {
            return ['product_unit_id' => null, 'unit' => Product::withTrashed()->with('unit:id,name')->find($productId)?->unit->name, 'unit_factor' => 1];
        }

        $package = ProductUnit::with('unit:id,name')
            ->whereKey($packageId)
            ->where('product_id', $productId)
            ->where(fn ($query) => $query->where('is_active', true)->when($line?->product_unit_id, fn ($query, $id) => $query->orWhere('id', $id)))
            ->first();

        if (! $package) {
            throw ValidationException::withMessages([
                'product_unit_id' => 'Satuan tidak tersedia untuk produk ini. Pilih satuan lain.',
            ]);
        }

        return ['product_unit_id' => $package->id, 'unit' => $package->unit->name, 'unit_factor' => (int) $package->factor];
    }

    /**
     * The filled-in prices of a line's new sell prices per customer type, or
     * null when none is filled in. Only active non-default types are allowed:
     * the default type's price is the line's sell_price.
     *
     * @param  array<int|string, mixed>  $prices
     * @return array<int, mixed>|null
     *
     * @throws ValidationException
     */
    private function typeSellPrices(array $prices): ?array
    {
        $prices = array_filter($prices, fn ($price) => $price !== null && $price !== '');
        $allowed = $this->priceCustomerTypes()->pluck('id')->all();

        foreach (array_keys($prices) as $typeId) {
            if (! in_array((int) $typeId, $allowed, true)) {
                throw ValidationException::withMessages([
                    'type_sell_prices' => 'Tipe pembeli tidak dikenal atau sudah nonaktif. Muat ulang halaman lalu isi harga lagi.',
                ]);
            }
        }

        $prices = collect($prices)->mapWithKeys(fn ($price, $typeId) => [(int) $typeId => $price])->all();

        return $prices === [] ? null : $prices;
    }

    /**
     * The active customer types other than the default one ("Umum"), whose
     * price is the product's general sell price.
     *
     * @return Collection<int, CustomerType>
     */
    private function priceCustomerTypes(): Collection
    {
        return CustomerType::active()
            ->ordered()
            ->where('is_default', false)
            ->get(['id', 'name']);
    }

    public function destroyItem(Request $request, StockEvent $stockEvent, StockEventItem $item): RedirectResponse
    {
        $this->ensureVisible($stockEvent, $request);
        $this->ensureEditable($stockEvent, $request);
        abort_unless($item->stock_event_id === $stockEvent->id, 404);

        DB::transaction(function () use ($request, $stockEvent, $item) {
            $this->lockEditable($stockEvent, $request);
            $item->delete();
        });

        return redirect()->back()->with('success', 'Barang dihapus dari daftar');
    }

    /**
     * Hand the receipt to an admin for approval.
     */
    public function submit(Request $request, StockEvent $stockEvent, StockEventService $service): RedirectResponse
    {
        $this->ensureVisible($stockEvent, $request);
        $service->submitReceipt($stockEvent, $request->user());

        return redirect()->back()->with('success', 'Penerimaan diajukan, menunggu persetujuan admin');
    }

    /**
     * Admin only: approve with the purchase prices (and optional new sell
     * prices) of the lines, which adds the stock.
     */
    public function complete(CompleteStockEventRequest $request, StockEvent $stockEvent, StockEventService $service): RedirectResponse
    {
        $data = $request->validated();

        $service->completeReceipt($stockEvent, $request->user(), $data['purchase_prices'] ?? [], $data['sell_prices'] ?? []);

        return redirect()->back()->with('success', 'Penerimaan disetujui, stok sudah diperbarui');
    }

    public function cancel(StockEvent $stockEvent, StockEventService $service): RedirectResponse
    {
        $this->ensureReceipt($stockEvent);
        $service->cancel($stockEvent);

        return redirect()->route('stock-events.index')->with('success', 'Penerimaan dibatalkan');
    }

    /**
     * Lock the event row and check it can still be changed by this user.
     * Completing takes the same lock, so a change to the lines or header waits
     * for a completion in progress and is then refused, instead of slipping
     * into a completed event. Call inside a DB transaction.
     */
    private function lockEditable(StockEvent $stockEvent, Request $request): StockEvent
    {
        $locked = StockEvent::whereKey($stockEvent->id)->lockForUpdate()->firstOrFail();
        $this->ensureEditable($locked, $request);

        return $locked;
    }
}
