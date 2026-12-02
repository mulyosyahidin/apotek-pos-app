<?php

namespace App\Http\Controllers;

use App\Enums\StockEventStatus;
use App\Enums\StockEventType;
use App\Enums\UserRole;
use App\Models\Product;
use App\Models\StockEvent;
use App\Models\StockOpnameItem;
use App\Models\Supplier;
use App\Services\StockEventService;
use App\Services\StockOpnameService;
use App\Services\StockOpnameSettings;
use App\Services\StockOpnameSheetRenderer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Stock opname (stock count). Cashiers and admins count; a cashier counts
 * blind (no system stock, difference or price is sent to the page), and only
 * an admin reviews and completes or cancels.
 *
 * A cashier only sees and opens their own opnames; an admin sees all. There
 * is still one open opname for the whole store (sales are held for it), so a
 * cashier cannot start one while another user's opname is open.
 */
class StockOpnameController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $isAdmin = $user->role === UserRole::ADMIN;
        $searchQuery = trim((string) $request->query('search'));
        $status = in_array($request->query('status'), StockEventStatus::values(), true) ? $request->query('status') : null;
        $startDate = $this->dateParam($request->query('start_date'));
        $endDate = $this->dateParam($request->query('end_date'));

        $events = StockEvent::where('type', StockEventType::STOCK_OPNAME->value)
            ->with('user:id,name')
            // A cashier only sees their own opnames.
            ->when(! $isAdmin, fn ($query) => $query->where('user_id', $user->id))
            ->withCount([
                'opnameItems as lines_count',
                'opnameItems as counted_count' => fn ($query) => $query->whereNotNull('counted_stock'),
            ])
            ->when($searchQuery !== '', function ($query) use ($searchQuery) {
                $like = '%'.$searchQuery.'%';

                $query->where(function ($query) use ($like) {
                    $query->where('number', 'LIKE', $like)
                        ->orWhere('note', 'LIKE', $like)
                        ->orWhereHas('user', fn ($q) => $q->where('name', 'LIKE', $like))
                        ->orWhereHas('opnameItems', fn ($q) => $q
                            ->where('batch_number', 'LIKE', $like)
                            ->orWhereHas('product', fn ($q) => $q->where('name', 'LIKE', $like)));
                });
            })
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($startDate, fn ($query) => $query->whereDate('event_date', '>=', $startDate))
            ->when($endDate, fn ($query) => $query->whereDate('event_date', '<=', $endDate))
            ->latest('id')
            ->paginate($this->perPage());

        // The open opname (draft or in review), if any: one at a time for the store.
        $open = StockEvent::where('draft_type', StockEvent::draftKey(StockEventType::STOCK_OPNAME, $user->id))
            ->first(['id', 'status', 'user_id']);
        $openIsVisible = $open && $this->canSee($open, $request);

        return Inertia::render('StockOpnames/Index', [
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
            'statuses' => StockEventStatus::labels(),
            'openStatus' => $openIsVisible ? $open->status : null,
            // Another user's opname is open: a cashier cannot start one now.
            'openByOther' => $open !== null && ! $openIsVisible,
            'success' => session('success'),
        ]);
    }

    /**
     * Start the opname draft, or open the one that already exists.
     */
    public function store(Request $request): RedirectResponse
    {
        $type = StockEventType::STOCK_OPNAME->value;
        $draftKey = StockEvent::draftKey(StockEventType::STOCK_OPNAME, $request->user()->id);
        $draft = StockEvent::where('draft_type', $draftKey)->first();

        if (! $draft) {
            try {
                $draft = StockEvent::create([
                    'number' => StockEvent::nextNumber(StockEventType::STOCK_OPNAME),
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

        // Another user's opname is open (a cashier cannot see it).
        if (! $this->canSee($draft, $request)) {
            throw ValidationException::withMessages(['event' => 'Sedang ada stok opname yang berjalan.']);
        }

        return redirect()->route('stock-opnames.show', $draft);
    }

    public function show(Request $request, StockEvent $stockEvent, StockOpnameService $service, StockOpnameSettings $settings): Response
    {
        $this->ensureVisible($stockEvent, $request);
        $stockEvent->load(['user:id,name', 'reviewRequester:id,name']);
        $isAdmin = $request->user()->role === UserRole::ADMIN;

        $items = $stockEvent->opnameItems()
            ->with(['product:id,name,unit,status', 'batch:id,stock,purchase_price', 'counter:id,name'])
            ->get()
            ->sortBy(fn (StockOpnameItem $item) => [
                mb_strtolower((string) $item->product?->name),
                $item->product_id,
                $item->expire_date ?? '9999-12-31',
                $item->id,
            ])
            ->values()
            ->map(fn (StockOpnameItem $item) => $this->itemData($item, $isAdmin, $stockEvent->isOpen()));

        return Inertia::render('StockOpnames/Show', [
            'event' => $stockEvent->only(['id', 'number', 'status', 'event_date', 'note', 'completed_at', 'created_at', 'review_requested_at', 'review_note']) + [
                'user' => $stockEvent->user?->only(['id', 'name']),
                'review_requester' => $stockEvent->reviewRequester?->name,
            ],
            'items' => $items,
            'progress' => [
                'lines' => $items->count(),
                'counted' => $items->whereNotNull('counted_stock')->count(),
            ],
            // The review numbers are for admins only (blind count for cashiers).
            'summary' => $isAdmin ? $service->summary($stockEvent) : null,
            'isAdmin' => $isAdmin,
            // Which sales the open draft holds back (Pengaturan > Stok Opname).
            'salesBlock' => $stockEvent->isOpen() ? [
                'mode' => $settings->salesBlock()->value,
                'label' => $settings->salesBlock()->label(),
            ] : null,
            'statuses' => StockEventStatus::labels(),
            'success' => session('success'),
        ]);
    }

    /**
     * Save the date and note of the draft.
     */
    public function update(Request $request, StockEvent $stockEvent): RedirectResponse
    {
        $this->ensureVisible($stockEvent, $request);

        $data = $request->validate([
            'event_date' => 'required|date|before_or_equal:today',
            'note' => 'nullable|string|max:255',
        ], [
            'event_date.required' => 'Tanggal stok opname tidak boleh kosong',
            'event_date.date' => 'Tanggal stok opname tidak valid',
            'event_date.before_or_equal' => 'Tanggal stok opname tidak boleh di masa depan',
            'note.max' => 'Catatan maksimal 255 karakter',
        ]);

        DB::transaction(function () use ($request, $stockEvent, $data) {
            $locked = StockEvent::whereKey($stockEvent->id)->lockForUpdate()->firstOrFail();
            $this->ensureEditable($locked, $request->user()->role === UserRole::ADMIN);
            $locked->update($data);
        });

        return redirect()->back()->with('success', 'Data stok opname disimpan');
    }

    /**
     * Add products to count: one product, the active products of a supplier,
     * or every active product.
     */
    public function addProducts(Request $request, StockEvent $stockEvent, StockOpnameService $service): RedirectResponse
    {
        $this->ensureVisible($stockEvent, $request);

        $data = $request->validate([
            'scope' => 'required|in:product,supplier,all',
            'product_id' => 'required_if:scope,product|nullable|integer|exists:products,id,deleted_at,NULL',
            'supplier_id' => 'required_if:scope,supplier|nullable|integer|exists:suppliers,id,deleted_at,NULL',
        ], [
            'product_id.required_if' => 'Pilih produk terlebih dahulu',
            'product_id.exists' => 'Produk tidak ditemukan',
            'supplier_id.required_if' => 'Pilih supplier terlebih dahulu',
            'supplier_id.exists' => 'Supplier tidak ditemukan',
        ]);

        // scope is validated to product, supplier or all.
        $added = match ($data['scope']) {
            'product' => $service->addProducts($stockEvent, [$data['product_id']], $request->user()),
            'supplier' => $service->addSupplier($stockEvent, Supplier::findOrFail($data['supplier_id']), $request->user()),
            default => $service->addAllActive($stockEvent, $request->user()),
        };

        return redirect()->back()->with('success', $added > 0
            ? $added.' batch ditambahkan ke daftar hitung'
            : 'Tidak ada batch baru: semua sudah ada di daftar');
    }

    public function removeProduct(Request $request, StockEvent $stockEvent, Product $product, StockOpnameService $service): RedirectResponse
    {
        $this->ensureVisible($stockEvent, $request);
        $service->removeProduct($stockEvent, $product->id, $request->user());

        return redirect()->back()->with('success', 'Produk '.$product->name.' dihapus dari stok opname');
    }

    /**
     * A batch found on the shelf that the system does not know. The purchase
     * price is the admin's to set; a cashier's line uses the product's latest
     * purchase price, which the admin sees and can correct by re-adding.
     */
    public function addNewBatch(Request $request, StockEvent $stockEvent, StockOpnameService $service): RedirectResponse
    {
        $this->ensureVisible($stockEvent, $request);
        $isAdmin = $request->user()->role === UserRole::ADMIN;

        $data = $request->validate([
            'product_id' => 'required|integer|exists:products,id,deleted_at,NULL',
            'batch_number' => 'required|string|max:32',
            'expire_date' => 'nullable|date',
            'counted_stock' => 'required|integer|min:0|max:65535',
            'purchase_price' => $isAdmin ? 'required|numeric|min:0|max:9999999999999' : 'prohibited',
            'note' => 'nullable|string|max:255',
        ], [
            'product_id.required' => 'Pilih produk terlebih dahulu',
            'product_id.exists' => 'Produk tidak ditemukan',
            'batch_number.required' => 'Nomor batch tidak boleh kosong',
            'batch_number.max' => 'Nomor batch maksimal 32 karakter',
            'expire_date.date' => 'Tanggal kedaluwarsa tidak valid',
            'counted_stock.required' => 'Jumlah fisik tidak boleh kosong',
            'counted_stock.integer' => 'Jumlah fisik harus berupa angka bulat',
            'counted_stock.min' => 'Jumlah fisik minimal 0',
            'counted_stock.max' => 'Jumlah fisik maksimal 65.535',
            'purchase_price.required' => 'Harga beli tidak boleh kosong',
            'purchase_price.numeric' => 'Harga beli harus berupa angka',
            'purchase_price.min' => 'Harga beli minimal 0',
            'note.max' => 'Catatan maksimal 255 karakter',
        ]);

        $product = Product::findOrFail($data['product_id']);

        $service->addNewBatch(
            $stockEvent,
            $product,
            $data['batch_number'],
            $data['expire_date'] ?? null,
            (float) ($data['purchase_price'] ?? $product->purchase_price),
            (int) $data['counted_stock'],
            $request->user(),
            $data['note'] ?? null,
        );

        return redirect()->back()->with('success', 'Batch baru ditambahkan');
    }

    /**
     * Record the physical count of one line.
     */
    public function count(Request $request, StockEvent $stockEvent, StockOpnameItem $item, StockOpnameService $service): RedirectResponse
    {
        $this->ensureLine($stockEvent, $item, $request);

        $data = $request->validate([
            'counted_stock' => 'required|integer|min:0|max:65535',
            'note' => 'nullable|string|max:255',
        ], [
            'counted_stock.required' => 'Jumlah fisik tidak boleh kosong',
            'counted_stock.integer' => 'Jumlah fisik harus berupa angka bulat',
            'counted_stock.min' => 'Jumlah fisik minimal 0',
            'counted_stock.max' => 'Jumlah fisik maksimal 65.535',
            'note.max' => 'Catatan maksimal 255 karakter',
        ]);

        $service->count($item, (int) $data['counted_stock'], $request->user(), $data['note'] ?? null);

        return redirect()->back();
    }

    public function destroyItem(Request $request, StockEvent $stockEvent, StockOpnameItem $item, StockOpnameService $service): RedirectResponse
    {
        $this->ensureLine($stockEvent, $item, $request);
        $service->removeNewBatch($item, $request->user());

        return redirect()->back()->with('success', 'Batch baru dihapus');
    }

    /**
     * The counter is done: hand the opname to an admin for review.
     */
    public function requestReview(Request $request, StockEvent $stockEvent, StockOpnameService $service): RedirectResponse
    {
        $this->ensureVisible($stockEvent, $request);
        $service->requestReview($stockEvent, $request->user());

        return redirect()->back()->with('success', 'Stok opname diajukan untuk direview admin');
    }

    /**
     * Admin only: send the opname in review back to the counters.
     */
    public function returnToCounter(Request $request, StockEvent $stockEvent, StockOpnameService $service): RedirectResponse
    {
        $this->ensureOpname($stockEvent);

        $data = $request->validate([
            'review_note' => 'nullable|string|max:255',
        ], [
            'review_note.max' => 'Catatan maksimal 255 karakter',
        ]);

        $service->returnToCounter($stockEvent, $request->user(), $data['review_note'] ?? null);

        return redirect()->back()->with('success', 'Stok opname dikembalikan untuk dihitung ulang');
    }

    /**
     * Admin only: fill every uncounted line with the system stock.
     */
    public function matchSystem(Request $request, StockEvent $stockEvent, StockOpnameService $service): RedirectResponse
    {
        $this->ensureOpname($stockEvent);
        $filled = $service->matchSystem($stockEvent, $request->user());

        return redirect()->back()->with('success', $filled.' batch diisi sama dengan stok sistem');
    }

    /**
     * Admin only: apply the counts.
     */
    public function complete(Request $request, StockEvent $stockEvent, StockOpnameService $service): RedirectResponse
    {
        $this->ensureOpname($stockEvent);
        $service->complete($stockEvent, $request->user());

        return redirect()->back()->with('success', 'Stok opname selesai, stok sudah disesuaikan');
    }

    /**
     * Admin only: cancel the draft or the opname in review; nothing in stock changes.
     */
    public function cancel(StockEvent $stockEvent, StockEventService $service): RedirectResponse
    {
        $this->ensureOpname($stockEvent);
        $service->cancel($stockEvent);

        return redirect()->route('stock-opnames.index')->with('success', 'Stok opname dibatalkan');
    }

    /**
     * The printable count sheet (HTML, printed by the browser). ?belum=1
     * lists only the batches not counted yet.
     */
    public function sheet(Request $request, StockEvent $stockEvent, StockOpnameSheetRenderer $renderer): HttpResponse
    {
        $this->ensureVisible($stockEvent, $request);

        return response($renderer->html($stockEvent, $request->user(), $request->boolean('belum')), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * The count sheet as an A4 PDF download.
     */
    public function sheetPdf(Request $request, StockEvent $stockEvent, StockOpnameSheetRenderer $renderer): HttpResponse
    {
        $this->ensureVisible($stockEvent, $request);
        $onlyUncounted = $request->boolean('belum');

        return response($renderer->pdf($stockEvent, $request->user(), $onlyUncounted), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$renderer->filename($stockEvent, $onlyUncounted).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * The data of one line for the page. A cashier gets no system stock,
     * difference or price (blind count).
     *
     * @return array<string, mixed>
     */
    private function itemData(StockOpnameItem $item, bool $isAdmin, bool $isOpen): array
    {
        $data = [
            'id' => $item->id,
            'product_id' => $item->product_id,
            'product_name' => $item->product?->name,
            'product_status' => $item->product?->status,
            'unit' => $item->product?->unit,
            'is_new_batch' => $item->is_new_batch,
            'batch_number' => $item->batch_number,
            'expire_date' => $item->expire_date,
            'counted_stock' => $item->counted_stock,
            'note' => $item->note,
            'counted_at' => $item->counted_at,
            'counter' => $item->counter?->name,
        ];

        if (! $isAdmin) {
            return $data;
        }

        $difference = $item->difference();
        $price = (float) ($item->is_new_batch ? $item->purchase_price : ($item->batch->purchase_price ?? 0));

        return $data + [
            'system_stock' => $item->system_stock,
            // While open, the stock the batch has right now (what "Sama dengan
            // sistem" would fill in); differs from system_stock after sales.
            'current_stock' => $isOpen && ! $item->is_new_batch ? (int) ($item->batch->stock ?? 0) : null,
            'difference' => $difference,
            'purchase_price' => $price,
            'difference_value' => $difference === null ? null : $difference * $price,
        ];
    }

    private function ensureOpname(StockEvent $stockEvent): void
    {
        abort_unless($stockEvent->type === StockEventType::STOCK_OPNAME->value, 404);
    }

    /**
     * A cashier may only open their own opnames: another user's is "not
     * found", so its existence is not revealed. An admin may open any.
     */
    private function ensureVisible(StockEvent $stockEvent, Request $request): void
    {
        $this->ensureOpname($stockEvent);
        abort_unless($this->canSee($stockEvent, $request), 404);
    }

    private function canSee(StockEvent $stockEvent, Request $request): bool
    {
        $user = $request->user();

        return $user->role === UserRole::ADMIN || $stockEvent->user_id === $user->id;
    }

    private function ensureLine(StockEvent $stockEvent, StockOpnameItem $item, Request $request): void
    {
        $this->ensureVisible($stockEvent, $request);
        abort_unless($item->stock_event_id === $stockEvent->id, 404);
    }

    /**
     * A draft can be changed by anyone counting; an opname in review only by an admin.
     */
    private function ensureEditable(StockEvent $stockEvent, bool $isAdmin): void
    {
        if (! $stockEvent->isOpen()) {
            throw ValidationException::withMessages(['event' => 'Stok opname ini sudah selesai atau dibatalkan, tidak bisa diubah.']);
        }

        if ($stockEvent->isInReview() && ! $isAdmin) {
            throw ValidationException::withMessages(['event' => 'Stok opname sedang menunggu review admin, tidak bisa diubah.']);
        }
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
}
