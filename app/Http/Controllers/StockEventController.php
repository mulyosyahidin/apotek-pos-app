<?php

namespace App\Http\Controllers;

use App\Enums\StockEventStatus;
use App\Enums\StockEventType;
use App\Enums\UserRole;
use App\Models\CustomerType;
use App\Models\StockEvent;
use App\Models\StockEventItem;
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
            ->with(['user:id,name', 'supplier:id,name'])
            // A cashier only sees their own receipts.
            ->when(! $isAdmin, fn ($query) => $query->where('user_id', $user->id))
            ->withCount('items')
            ->when($searchQuery !== '', function ($query) use ($searchQuery) {
                $like = '%'.$searchQuery.'%';

                $query->where(function ($query) use ($like) {
                    $query->where('number', 'LIKE', $like)
                        ->orWhere('reference_number', 'LIKE', $like)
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
    public function store(Request $request): RedirectResponse
    {
        $type = $request->validate([
            'type' => 'required|in:'.StockEventType::RECEIPT->value,
        ])['type'];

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

        $stockEvent->load(['user:id,name', 'supplier:id,name', 'reviewRequester:id,name', 'items.product:id,name,unit,status,purchase_price,general_sell_price,stock', 'items.product.prices']);
        $isAdmin = $request->user()->role === UserRole::ADMIN;
        // The types an admin can give a new sell price besides the general one.
        $customerTypes = $isAdmin ? $this->priceCustomerTypes() : collect();

        $event = $stockEvent->only([
            'id', 'number', 'type', 'status', 'supplier_id', 'reference_number', 'event_date', 'note',
            'completed_at', 'review_requested_at',
        ]) + [
            'user' => $stockEvent->user?->only(['id', 'name']),
            'supplier' => $stockEvent->supplier?->only(['id', 'name']),
            'review_requester' => $stockEvent->reviewRequester?->name,
            'items' => $stockEvent->items->map(fn (StockEventItem $item) => $this->itemData($item, $isAdmin, $customerTypes))->values(),
        ];

        return Inertia::render('StockEvents/Show', [
            'event' => $event,
            'isAdmin' => $isAdmin,
            'customerTypes' => $customerTypes->map->only(['id', 'name'])->values(),
            'typeLabel' => StockEventType::labels()[$stockEvent->type] ?? $stockEvent->type,
            'statuses' => StockEventStatus::labels(),
            'success' => session('success'),
        ]);
    }

    /**
     * One line for the page. Prices are for admins only: a cashier gets
     * neither the line's prices nor the product's.
     *
     * @param  Collection<int, CustomerType>  $customerTypes
     * @return array<string, mixed>
     */
    private function itemData(StockEventItem $item, bool $isAdmin, Collection $customerTypes): array
    {
        $product = $item->product;

        $data = $item->only(['id', 'product_id', 'batch_number', 'expire_date', 'quantity']) + [
            'product' => $product?->only(['id', 'name', 'unit', 'status', 'stock']),
        ];

        if (! $isAdmin) {
            return $data;
        }

        return $data + [
            'purchase_price' => $item->purchase_price,
            'sell_price' => $item->sell_price,
            'type_sell_prices' => (object) ($item->type_sell_prices ?? []),
            // Prefills the price an approving admin enters.
            'last_purchase_price' => $product?->purchase_price,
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
    public function update(Request $request, StockEvent $stockEvent): RedirectResponse
    {
        $this->ensureVisible($stockEvent, $request);
        $this->ensureEditable($stockEvent, $request);

        $data = $request->validate([
            'supplier_id' => 'nullable|exists:suppliers,id,deleted_at,NULL',
            'reference_number' => 'nullable|string|max:64',
            'event_date' => 'required|date|before_or_equal:today',
            'note' => 'nullable|string|max:255',
        ], [
            'supplier_id.exists' => 'Supplier tidak ditemukan',
            'reference_number.max' => 'Nomor faktur maksimal 64 karakter',
            'event_date.required' => 'Tanggal penerimaan tidak boleh kosong',
            'event_date.date' => 'Tanggal penerimaan tidak valid',
            'event_date.before_or_equal' => 'Tanggal penerimaan tidak boleh di masa depan',
            'note.max' => 'Catatan maksimal 255 karakter',
        ]);

        DB::transaction(fn () => $this->lockEditable($stockEvent, $request)->update($data));

        return redirect()->back()->with('success', 'Data penerimaan disimpan');
    }

    public function storeItem(Request $request, StockEvent $stockEvent): RedirectResponse
    {
        $this->ensureVisible($stockEvent, $request);
        $this->ensureEditable($stockEvent, $request);

        $data = $this->validatedItem($request, $stockEvent, withProduct: true);

        DB::transaction(fn () => $this->lockEditable($stockEvent, $request)->items()->create($data));

        return redirect()->back()->with('success', 'Barang ditambahkan');
    }

    /**
     * Change a line of a draft. The product stays; delete the line to use another.
     */
    public function updateItem(Request $request, StockEvent $stockEvent, StockEventItem $item): RedirectResponse
    {
        $this->ensureVisible($stockEvent, $request);
        $this->ensureEditable($stockEvent, $request);
        abort_unless($item->stock_event_id === $stockEvent->id, 404);

        $data = $this->validatedItem($request, $stockEvent, withProduct: false, product: $item->product_id, ignore: $item);

        DB::transaction(function () use ($request, $stockEvent, $item, $data) {
            $this->lockEditable($stockEvent, $request);
            $item->update($data);
        });

        return redirect()->back()->with('success', 'Barang diperbarui');
    }

    /**
     * Validate a line and refuse a second line with the same product, batch and expiry.
     *
     * @return array<string, mixed>
     */
    private function validatedItem(Request $request, StockEvent $stockEvent, bool $withProduct, ?int $product = null, ?StockEventItem $ignore = null): array
    {
        // Prices are the admin's: a cashier sends none (the admin fills in the
        // purchase price when approving).
        $isAdmin = $request->user()->role === UserRole::ADMIN;

        $data = $request->validate([
            ...($withProduct ? ['product_id' => 'required|exists:products,id,deleted_at,NULL'] : []),
            'batch_number' => 'required|string|max:32',
            'expire_date' => 'nullable|date|after:today',
            'quantity' => 'required|integer|min:1|max:65535',
            'purchase_price' => $isAdmin ? 'required|numeric|min:0|max:9999999999999' : 'prohibited',
            // A sell price of 0 would give the product away, so it is refused.
            'sell_price' => $isAdmin ? 'nullable|numeric|gt:0|max:9999999999999' : 'prohibited',
            'type_sell_prices' => $isAdmin ? 'nullable|array' : 'prohibited',
            'type_sell_prices.*' => 'nullable|numeric|gt:0|max:9999999999999',
        ], [
            'purchase_price.prohibited' => 'Harga beli diisi oleh admin saat menyetujui penerimaan',
            'sell_price.prohibited' => 'Harga jual diatur oleh admin',
            'product_id.required' => 'Pilih produk terlebih dahulu',
            'product_id.exists' => 'Produk tidak ditemukan',
            'batch_number.required' => 'Nomor batch tidak boleh kosong',
            'batch_number.max' => 'Nomor batch maksimal 32 karakter',
            'expire_date.date' => 'Tanggal kedaluwarsa tidak valid',
            'expire_date.after' => 'Tanggal kedaluwarsa harus setelah hari ini',
            'quantity.required' => 'Jumlah tidak boleh kosong',
            'quantity.integer' => 'Jumlah harus berupa angka bulat',
            'quantity.min' => 'Jumlah minimal 1',
            'quantity.max' => 'Jumlah maksimal 65.535',
            'purchase_price.required' => 'Harga beli tidak boleh kosong',
            'purchase_price.numeric' => 'Harga beli harus berupa angka',
            'purchase_price.min' => 'Harga beli minimal 0',
            'sell_price.numeric' => 'Harga jual harus berupa angka',
            'sell_price.gt' => 'Harga jual harus lebih dari 0',
            'type_sell_prices.prohibited' => 'Harga jual diatur oleh admin',
            'type_sell_prices.array' => 'Format harga jual tidak valid',
            'type_sell_prices.*.numeric' => 'Harga jual harus berupa angka',
            'type_sell_prices.*.gt' => 'Harga jual harus lebih dari 0',
        ]);

        $data['expire_date'] = $data['expire_date'] ?? null;

        if ($isAdmin) {
            $data['sell_price'] = $data['sell_price'] ?? null;
            $data['type_sell_prices'] = $this->typeSellPrices($data['type_sell_prices'] ?? []);
        }
        $productId = $data['product_id'] ?? $product;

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
    public function complete(Request $request, StockEvent $stockEvent, StockEventService $service): RedirectResponse
    {
        $this->ensureReceipt($stockEvent);

        $data = $request->validate([
            'purchase_prices' => 'nullable|array',
            'purchase_prices.*' => 'required|numeric|min:0|max:9999999999999',
            'sell_prices' => 'nullable|array',
            'sell_prices.*' => 'nullable|numeric|gt:0|max:9999999999999',
        ], [
            'purchase_prices.*.required' => 'Harga beli tidak boleh kosong',
            'purchase_prices.*.numeric' => 'Harga beli harus berupa angka',
            'purchase_prices.*.min' => 'Harga beli minimal 0',
            'sell_prices.*.numeric' => 'Harga jual harus berupa angka',
            'sell_prices.*.gt' => 'Harga jual harus lebih dari 0',
        ]);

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

    /**
     * A cashier may only open their own receipts: another user's is "not
     * found", so its existence is not revealed. An admin may open any.
     */
    private function ensureVisible(StockEvent $stockEvent, Request $request): void
    {
        $this->ensureReceipt($stockEvent);

        $user = $request->user();

        abort_unless($user->role === UserRole::ADMIN || $stockEvent->user_id === $user->id, 404);
    }

    private function ensureReceipt(StockEvent $stockEvent): void
    {
        abort_unless($stockEvent->type === StockEventType::RECEIPT->value, 404);
    }

    /**
     * A draft can be changed by anyone entering it; a receipt waiting for
     * approval only by an admin.
     */
    private function ensureEditable(StockEvent $stockEvent, Request $request): void
    {
        if (! $stockEvent->isOpen()) {
            throw ValidationException::withMessages(['event' => 'Event ini sudah selesai atau dibatalkan, tidak bisa diubah.']);
        }

        if ($stockEvent->isWaitingApproval() && $request->user()->role !== UserRole::ADMIN) {
            throw ValidationException::withMessages(['event' => 'Penerimaan ini sudah diajukan dan menunggu persetujuan admin, tidak bisa diubah.']);
        }
    }
}
