<?php

namespace App\Http\Controllers;

use App\Enums\StockEventStatus;
use App\Enums\StockEventType;
use App\Models\StockEvent;
use App\Models\StockEventItem;
use App\Services\StockEventService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Goods receipts. Other event types (stock opname) have their own controller,
 * so every action here refuses an event of another type.
 */
class StockEventController extends Controller
{
    public function index(): Response
    {
        $searchQuery = trim((string) request('search'));
        $status = request('status');
        $status = in_array($status, StockEventStatus::values(), true) ? $status : null;
        $startDate = $this->dateParam(request('start_date'));
        $endDate = $this->dateParam(request('end_date'));

        $events = StockEvent::where('type', StockEventType::RECEIPT->value)
            ->with(['user:id,name', 'supplier:id,name'])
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
            'drafts' => StockEvent::where('draft_type', StockEventType::RECEIPT->value)
                ->pluck('id', 'type'),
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

        $draft = StockEvent::where('draft_type', $type)->first();

        if (! $draft) {
            try {
                $draft = StockEvent::create([
                    'number' => StockEvent::nextNumber(StockEventType::from($type)),
                    'type' => $type,
                    'status' => StockEventStatus::DRAFT->value,
                    'draft_type' => $type,
                    'user_id' => $request->user()->id,
                    'event_date' => today(),
                ]);
            } catch (UniqueConstraintViolationException $e) {
                // Someone else started the draft at the same moment.
                $draft = StockEvent::where('draft_type', $type)->first() ?? throw $e;
            }
        }

        return redirect()->route('stock-events.show', $draft);
    }

    public function show(StockEvent $stockEvent): Response
    {
        $this->ensureReceipt($stockEvent);
        $stockEvent->load(['user:id,name', 'supplier:id,name', 'items.product:id,name,unit,status,purchase_price,general_sell_price,stock']);

        // Admin only (routes/web.php): the receipt carries purchase prices.
        return Inertia::render('StockEvents/Show', [
            'event' => $stockEvent,
            'typeLabel' => StockEventType::labels()[$stockEvent->type] ?? $stockEvent->type,
            'statuses' => StockEventStatus::labels(),
            'success' => session('success'),
        ]);
    }

    /**
     * Save the header (supplier, invoice number, date, note) of a draft.
     */
    public function update(Request $request, StockEvent $stockEvent): RedirectResponse
    {
        $this->ensureReceipt($stockEvent);
        $this->ensureDraft($stockEvent);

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

        DB::transaction(fn () => $this->lockDraft($stockEvent)->update($data));

        return redirect()->back()->with('success', 'Data penerimaan disimpan');
    }

    public function storeItem(Request $request, StockEvent $stockEvent): RedirectResponse
    {
        $this->ensureReceipt($stockEvent);
        $this->ensureDraft($stockEvent);

        $data = $this->validatedItem($request, $stockEvent, withProduct: true);

        DB::transaction(fn () => $this->lockDraft($stockEvent)->items()->create($data));

        return redirect()->back()->with('success', 'Barang ditambahkan');
    }

    /**
     * Change a line of a draft. The product stays; delete the line to use another.
     */
    public function updateItem(Request $request, StockEvent $stockEvent, StockEventItem $item): RedirectResponse
    {
        $this->ensureReceipt($stockEvent);
        $this->ensureDraft($stockEvent);
        abort_unless($item->stock_event_id === $stockEvent->id, 404);

        $data = $this->validatedItem($request, $stockEvent, withProduct: false, product: $item->product_id, ignore: $item);

        DB::transaction(function () use ($stockEvent, $item, $data) {
            $this->lockDraft($stockEvent);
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
        $data = $request->validate([
            ...($withProduct ? ['product_id' => 'required|exists:products,id,deleted_at,NULL'] : []),
            'batch_number' => 'required|string|max:32',
            'expire_date' => 'nullable|date|after:today',
            'quantity' => 'required|integer|min:1|max:65535',
            'purchase_price' => 'required|numeric|min:0|max:9999999999999',
            'sell_price' => 'nullable|numeric|min:0|max:9999999999999',
        ], [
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
            'sell_price.min' => 'Harga jual minimal 0',
        ]);

        $data['expire_date'] = $data['expire_date'] ?? null;
        $data['sell_price'] = $data['sell_price'] ?? null;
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

    public function destroyItem(StockEvent $stockEvent, StockEventItem $item): RedirectResponse
    {
        $this->ensureReceipt($stockEvent);
        $this->ensureDraft($stockEvent);
        abort_unless($item->stock_event_id === $stockEvent->id, 404);

        DB::transaction(function () use ($stockEvent, $item) {
            $this->lockDraft($stockEvent);
            $item->delete();
        });

        return redirect()->back()->with('success', 'Barang dihapus dari daftar');
    }

    public function complete(Request $request, StockEvent $stockEvent, StockEventService $service): RedirectResponse
    {
        $this->ensureReceipt($stockEvent);
        $service->completeReceipt($stockEvent, $request->user());

        return redirect()->back()->with('success', 'Penerimaan selesai, stok sudah diperbarui');
    }

    public function cancel(StockEvent $stockEvent, StockEventService $service): RedirectResponse
    {
        $this->ensureReceipt($stockEvent);
        $service->cancel($stockEvent);

        return redirect()->route('stock-events.index')->with('success', 'Draft dibatalkan');
    }

    /**
     * Lock the event row and check it is still a draft. Completing takes the
     * same lock, so a change to the lines or header waits for a completion in
     * progress and is then refused, instead of slipping into a completed event.
     * Call inside a DB transaction.
     */
    private function lockDraft(StockEvent $stockEvent): StockEvent
    {
        $locked = StockEvent::whereKey($stockEvent->id)->lockForUpdate()->firstOrFail();
        $this->ensureDraft($locked);

        return $locked;
    }

    private function ensureReceipt(StockEvent $stockEvent): void
    {
        abort_unless($stockEvent->type === StockEventType::RECEIPT->value, 404);
    }

    private function ensureDraft(StockEvent $stockEvent): void
    {
        if (! $stockEvent->isDraft()) {
            throw ValidationException::withMessages(['event' => 'Event ini sudah selesai atau dibatalkan, tidak bisa diubah.']);
        }
    }
}
