<?php

namespace App\Http\Controllers;

use App\Enums\PurchaseOrderStatus;
use App\Enums\StockEventStatus;
use App\Enums\UserRole;
use App\Http\Requests\PurchaseOrder\ClosePurchaseOrderRequest;
use App\Http\Requests\PurchaseOrder\OrderPurchaseOrderRequest;
use App\Http\Requests\PurchaseOrder\ReturnPurchaseOrderRequest;
use App\Http\Requests\PurchaseOrder\StorePurchaseOrderItemRequest;
use App\Http\Requests\PurchaseOrder\StorePurchaseOrderRequest;
use App\Http\Requests\PurchaseOrder\UpdatePurchaseOrderItemRequest;
use App\Http\Requests\PurchaseOrder\UpdatePurchaseOrderRequest;
use App\Models\Pharmacist;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockEvent;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PurchaseOrderLetterRenderer;
use App\Services\PurchaseOrderProgress;
use App\Services\PurchaseOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Purchase orders (Pemesanan). Everyone sees every order: a supplier's draft
 * is shared, so cashiers add to the same list. Prices are for admins only.
 */
class PurchaseOrderController extends Controller
{
    public function __construct(
        private PurchaseOrderService $orders,
        private PurchaseOrderProgress $progress,
    ) {}

    public function index(Request $request): Response
    {
        $isAdmin = $this->isAdmin($request->user());

        $searchQuery = trim((string) $request->query('search'));
        $status = PurchaseOrderStatus::tryFrom((string) $request->query('status'));
        $startDate = $this->dateParam($request->query('start_date'));
        $endDate = $this->dateParam($request->query('end_date'));

        $orders = PurchaseOrder::query()
            ->with(['supplier:id,name', 'user:id,name'])
            ->withCount('items')
            // The estimate of the priced lines, for admins.
            ->when($isAdmin, fn ($query) => $query->addSelect([
                'estimated_total' => PurchaseOrderItem::query()
                    ->selectRaw('COALESCE(SUM(quantity * purchase_price), 0)')
                    ->whereColumn('purchase_order_id', 'purchase_orders.id'),
            ]))
            ->when($searchQuery !== '', function ($query) use ($searchQuery) {
                $like = '%'.$searchQuery.'%';

                $query->where(fn ($query) => $query
                    ->where('number', 'LIKE', $like)
                    ->orWhere('note', 'LIKE', $like)
                    ->orWhereHas('supplier', fn ($q) => $q->where('name', 'LIKE', $like))
                    ->orWhereHas('items.product', fn ($q) => $q->where('name', 'LIKE', $like)));
            })
            ->when($status, fn ($query) => $query->where('status', $status->value))
            ->when($startDate, fn ($query) => $query->whereDate('order_date', '>=', $startDate))
            ->when($endDate, fn ($query) => $query->whereDate('order_date', '<=', $endDate))
            ->latest('id')
            ->paginate($this->perPage())
            ->withQueryString();

        return Inertia::render('PurchaseOrders/Index', [
            'items' => collect($orders->items())->map(fn (PurchaseOrder $order) => [
                'id' => $order->id,
                'number' => $order->displayNumber(),
                'has_number' => $order->number !== null,
                'status' => $order->status->value,
                'order_date' => $order->order_date->toDateString(),
                'supplier' => $order->supplier?->name,
                'user' => $order->user?->name,
                'items_count' => $order->items_count,
                ...($isAdmin ? ['estimated_total' => (float) $order->getAttribute('estimated_total')] : []),
            ]),
            'meta' => [
                'current_page' => $orders->currentPage(),
                'total_pages' => $orders->lastPage(),
                'per_page' => $orders->perPage(),
                'total_items' => $orders->total(),
            ],
            'filters' => [
                'search' => $searchQuery !== '' ? $searchQuery : null,
                'status' => $status?->value,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'statuses' => PurchaseOrderStatus::labels(),
            'isAdmin' => $isAdmin,
            'success' => session('success'),
        ]);
    }

    /**
     * Open the supplier's order being put together, or start one.
     */
    public function store(StorePurchaseOrderRequest $request): RedirectResponse
    {
        $supplier = Supplier::withTrashed()->findOrFail($request->validated('supplier_id'));
        $order = $this->orders->draftFor($supplier, $request->user());

        return redirect()->route('purchase-orders.show', $order);
    }

    public function show(Request $request, PurchaseOrder $purchaseOrder): Response
    {
        $user = $request->user();
        $isAdmin = $this->isAdmin($user);

        $purchaseOrder->load([
            'supplier:id,name,phone_number', 'user:id,name', 'reviewRequester:id,name', 'orderer:id,name', 'closer:id,name',
            'items' => fn ($query) => $query->orderBy('id'),
            'items.product:id,name,unit_id,status,stock',
            'items.product.unit:id,name',
            'items.product.packages.unit:id,name',
        ]);

        $status = $purchaseOrder->status;
        $open = $status->isOpen();
        $canEdit = $open && ($status === PurchaseOrderStatus::DRAFT || $isAdmin);
        // Base units per product come in by completed receipts.
        $received = $purchaseOrder->number !== null ? $this->progress->received($purchaseOrder) : collect();
        $receipts = $purchaseOrder->receipts()->with('user:id,name')->latest('id')->get();

        return Inertia::render('PurchaseOrders/Show', [
            'order' => [
                'id' => $purchaseOrder->id,
                'number' => $purchaseOrder->displayNumber(),
                'has_number' => $purchaseOrder->number !== null,
                'status' => $status->value,
                'order_date' => $purchaseOrder->order_date->toDateString(),
                'note' => $purchaseOrder->note,
                'supplier' => $purchaseOrder->supplier?->only(['id', 'name', 'phone_number']),
                'user' => $purchaseOrder->user?->name,
                'created_at' => $purchaseOrder->created_at,
                'review_requester' => $purchaseOrder->reviewRequester?->name,
                'review_requested_at' => $purchaseOrder->review_requested_at,
                'review_note' => $purchaseOrder->review_note,
                'orderer' => $purchaseOrder->orderer?->name,
                'pharmacist_name' => $purchaseOrder->pharmacist_name,
                'pharmacist_license' => $purchaseOrder->pharmacist_license,
                'ordered_at' => $purchaseOrder->ordered_at,
                'closer' => $purchaseOrder->closer?->name,
                'closed_at' => $purchaseOrder->closed_at,
                'close_note' => $purchaseOrder->close_note,
                'cancelled_at' => $purchaseOrder->cancelled_at,
                'items' => $purchaseOrder->items->map(fn (PurchaseOrderItem $item) => $this->itemData($item, $purchaseOrder, $isAdmin, $canEdit)
                    + ['received' => (int) $received->get($item->product_id, 0)])->values(),
                // The goods receipts of the order; a cashier opens only their own.
                'receipts' => $receipts->map(fn (StockEvent $receipt) => [
                    'id' => $receipt->id,
                    'number' => $receipt->number,
                    'status' => $receipt->status,
                    'status_label' => StockEventStatus::labels()[$receipt->status] ?? $receipt->status,
                    'event_date' => $receipt->event_date,
                    'reference_number' => $receipt->reference_number,
                    'user' => $receipt->user?->name,
                    'can_open' => $isAdmin || $receipt->user_id === $user->id,
                ])->values(),
            ],
            'summary' => $isAdmin ? $this->orders->summary($purchaseOrder) : null,
            'can' => [
                'edit' => $canEdit,
                'submit' => ! $isAdmin && $status === PurchaseOrderStatus::DRAFT,
                'return' => $isAdmin && $status === PurchaseOrderStatus::WAITING_APPROVAL,
                'order' => $isAdmin && $status->isDraft(),
                'close' => $isAdmin && $status->isAwaitingGoods(),
                'cancel' => $isAdmin
                    ? $open && $status !== PurchaseOrderStatus::PARTIALLY_RECEIVED && $received->sum() === 0
                    : $status === PurchaseOrderStatus::DRAFT && $purchaseOrder->user_id === $user->id,
                // Its goods come in through a goods receipt.
                'receive' => $status->isAwaitingGoods(),
                // The order letter needs the number given when it is ordered.
                'print' => $purchaseOrder->number !== null,
            ],
            // Who may sign the order letter, the responsible pharmacist first.
            'pharmacists' => $isAdmin && $status->isDraft() ? $this->pharmacistOptions() : [],
            'defaultPharmacistId' => $isAdmin && $status->isDraft()
                ? Pharmacist::active()->where('is_responsible', true)->value('id')
                : null,
            'isAdmin' => $isAdmin,
            'statuses' => PurchaseOrderStatus::labels(),
            'today' => today()->toDateString(),
            'success' => session('success'),
        ]);
    }

    /**
     * One line for the page. Prices are for admins only.
     *
     * @return array<string, mixed>
     */
    private function itemData(PurchaseOrderItem $item, PurchaseOrder $order, bool $isAdmin, bool $canEdit): array
    {
        $product = $item->product;

        $data = [
            'id' => $item->id,
            'product_id' => $item->product_id,
            'product_unit_id' => $item->product_unit_id,
            'unit' => $item->unit,
            'unit_factor' => $item->unit_factor,
            'quantity' => $item->quantity,
            'note' => $item->note,
            // A package removed from the product since the line was added.
            'missing_package' => $canEdit && $item->product_unit_id === null && $item->unit_factor > 1,
            'product' => $product ? [
                ...$product->only(['id', 'name', 'status', 'stock']),
                'unit' => $product->unit?->name,
                'deleted' => $product->trashed(),
                // For the stock spelled out in packages.
                'packages' => $product->packages
                    ->where('is_active', true)
                    ->map(fn (ProductUnit $package) => ['unit' => $package->unit->name, 'factor' => $package->factor])
                    ->values(),
            ] : null,
            // The units the line may be changed to: the active packages, plus its own.
            'unit_options' => $canEdit && $product
                ? $product->packages
                    ->filter(fn (ProductUnit $option) => $option->is_active || $option->id === $item->product_unit_id)
                    ->map(fn (ProductUnit $option) => ['id' => $option->id, 'unit' => $option->unit->name, 'factor' => $option->factor])
                    ->values()
                : [],
            // Other open orders for the product, so it is not ordered twice.
            'other_orders' => $order->status->isOpen() ? $this->orders->openOrdersFor($item->product_id, $order->id) : [],
        ];

        if (! $isAdmin) {
            return $data;
        }

        return $data + ['purchase_price' => $item->purchase_price];
    }

    /**
     * The other open orders for a product, to warn before it is added.
     */
    public function openOrders(PurchaseOrder $purchaseOrder, Product $product): JsonResponse
    {
        return response()->json($this->orders->openOrdersFor($product->id, $purchaseOrder->id));
    }

    public function update(UpdatePurchaseOrderRequest $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $this->orders->updateNote($purchaseOrder, $request->validated('note'), $request->user());

        return back()->with('success', 'Catatan disimpan');
    }

    public function storeItem(StorePurchaseOrderItemRequest $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $data = $request->validated();

        $this->orders->addItem(
            $purchaseOrder,
            Product::withTrashed()->findOrFail($data['product_id']),
            (int) $data['quantity'],
            isset($data['product_unit_id']) ? (int) $data['product_unit_id'] : null,
            $request->user(),
            $data['purchase_price'] ?? null,
            $data['note'] ?? null,
        );

        return back()->with('success', 'Barang ditambahkan');
    }

    public function updateItem(UpdatePurchaseOrderItemRequest $request, PurchaseOrder $purchaseOrder, PurchaseOrderItem $item): RedirectResponse
    {
        $data = $request->validated();

        $this->orders->updateItem(
            $item,
            (int) $data['quantity'],
            isset($data['product_unit_id']) ? (int) $data['product_unit_id'] : null,
            $request->user(),
            $data['purchase_price'] ?? null,
            $data['note'] ?? null,
        );

        return back()->with('success', 'Barang diperbarui');
    }

    public function destroyItem(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderItem $item): RedirectResponse
    {
        $this->orders->removeItem($item, $request->user());

        return back()->with('success', 'Barang dihapus');
    }

    public function submit(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $this->orders->submit($purchaseOrder, $request->user());

        return back()->with('success', 'Pemesanan diajukan ke admin');
    }

    public function returnToSubmitter(ReturnPurchaseOrderRequest $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $this->orders->returnToSubmitter($purchaseOrder, $request->user(), $request->validated('review_note'));

        return back()->with('success', 'Pemesanan dikembalikan ke kasir');
    }

    public function order(OrderPurchaseOrderRequest $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $pharmacistId = $request->validated('pharmacist_id');

        $this->orders->order(
            $purchaseOrder,
            $request->user(),
            Carbon::createFromFormat('Y-m-d', $request->validated('order_date'))->startOfDay(),
            $pharmacistId ? Pharmacist::findOrFail($pharmacistId) : null,
        );

        return back()->with('success', 'Pemesanan ditandai dipesan dengan nomor '.$purchaseOrder->fresh()?->number);
    }

    public function close(ClosePurchaseOrderRequest $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $this->orders->close($purchaseOrder, $request->user(), $request->validated('close_note'));

        return back()->with('success', 'Pemesanan ditutup');
    }

    /**
     * Receive the order's goods: open the user's goods receipt for it.
     */
    public function receive(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $receipt = $this->orders->receiptFor($purchaseOrder, $request->user());

        return redirect()->route('stock-events.show', $receipt);
    }

    public function cancel(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $this->orders->cancel($purchaseOrder, $request->user());

        return back()->with('success', 'Pemesanan dibatalkan');
    }

    /**
     * The order letter as an HTML page that opens the print dialog.
     */
    public function letter(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderLetterRenderer $renderer): HttpResponse
    {
        $this->ensureLetter($purchaseOrder);

        return response($renderer->html($purchaseOrder, $request->user()), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * The order letter as an A4 PDF download.
     */
    public function letterPdf(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderLetterRenderer $renderer): HttpResponse
    {
        $this->ensureLetter($purchaseOrder);

        return response($renderer->pdf($purchaseOrder, $request->user()), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$renderer->filename($purchaseOrder).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * A draft has no number yet, so no order letter.
     */
    private function ensureLetter(PurchaseOrder $purchaseOrder): void
    {
        abort_if($purchaseOrder->number === null, 404);
    }

    /**
     * The active pharmacists, the responsible one first.
     *
     * @return list<array{id: int, name: string, license_number: string, license_status: ?string, is_responsible: bool}>
     */
    private function pharmacistOptions(): array
    {
        return Pharmacist::active()
            ->ordered()
            ->get()
            ->map(fn (Pharmacist $pharmacist) => [
                'id' => $pharmacist->id,
                'name' => $pharmacist->name,
                'license_number' => $pharmacist->license_number,
                'license_status' => $pharmacist->licenseStatus(),
                'is_responsible' => $pharmacist->is_responsible,
            ])
            ->values()
            ->all();
    }

    private function isAdmin(User $user): bool
    {
        return $user->role === UserRole::ADMIN;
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
