<?php

namespace App\Http\Controllers;

use App\Enums\StockEventStatus;
use App\Enums\StockEventType;
use App\Enums\StockOutReason;
use App\Enums\UserRole;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\StockEvent;
use App\Models\StockEventItem;
use App\Services\DisposalReportRenderer;
use App\Services\StockOutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Stock out (Barang Keluar): stock leaving for another reason than a sale.
 * Cashiers and admins enter it per batch; a cashier submits it and an admin
 * approves (completes) it or sends it back. An admin can also complete their
 * own draft directly. See App\Services\StockOutService.
 *
 * A cashier only sees and opens their own stock outs, without purchase
 * prices or loss values; an admin sees all.
 */
class StockOutController extends Controller
{
    /** Witnesses on a destruction report. */
    private const MAX_WITNESSES = 5;

    public function index(Request $request): Response
    {
        $user = $request->user();
        $isAdmin = $user->role === UserRole::ADMIN;

        $searchQuery = trim((string) $request->query('search'));
        $status = $this->option($request->query('status'), $this->statuses());
        $reason = $this->option($request->query('reason'), StockOutReason::labels());
        $startDate = $this->dateParam($request->query('start_date'));
        $endDate = $this->dateParam($request->query('end_date'));

        $events = StockEvent::where('type', StockEventType::STOCK_OUT->value)
            ->with('user:id,name')
            ->when(! $isAdmin, fn ($query) => $query->where('user_id', $user->id))
            ->withCount('items')
            ->withSum('items as quantity', 'quantity')
            // Loss value: the price saved on completion, else the batch's current one.
            ->when($isAdmin, fn ($query) => $query->selectSub(
                StockEventItem::query()
                    ->leftJoin('product_batches', 'product_batches.id', '=', 'stock_event_items.product_batch_id')
                    ->whereColumn('stock_event_items.stock_event_id', 'stock_events.id')
                    ->selectRaw('COALESCE(SUM(stock_event_items.quantity * COALESCE(stock_event_items.purchase_price, product_batches.purchase_price, 0)), 0)'),
                'loss_value',
            ))
            ->when($searchQuery !== '', function ($query) use ($searchQuery) {
                $like = '%'.$searchQuery.'%';

                $query->where(function ($query) use ($like) {
                    $query->where('number', 'LIKE', $like)
                        ->orWhere('note', 'LIKE', $like)
                        ->orWhereHas('user', fn ($q) => $q->where('name', 'LIKE', $like))
                        ->orWhereHas('items', fn ($q) => $q
                            ->where('batch_number', 'LIKE', $like)
                            ->orWhereHas('product', fn ($q) => $q->where('name', 'LIKE', $like)));
                });
            })
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($reason, fn ($query) => $query->where('reason', $reason))
            ->when($startDate, fn ($query) => $query->whereDate('event_date', '>=', $startDate))
            ->when($endDate, fn ($query) => $query->whereDate('event_date', '<=', $endDate))
            ->latest('id')
            ->paginate($this->perPage());

        return Inertia::render('StockOuts/Index', [
            'items' => collect($events->items())->map(fn (StockEvent $event) => $event->only([
                'id', 'number', 'reason', 'status', 'event_date', 'items_count',
            ]) + [
                'quantity' => (int) $event->getAttribute('quantity'),
                'user' => $event->user?->only(['id', 'name']),
                ...($isAdmin ? ['loss_value' => (float) $event->getAttribute('loss_value')] : []),
            ])->values(),
            'meta' => [
                'current_page' => $events->currentPage(),
                'total_pages' => $events->lastPage(),
                'per_page' => $events->perPage(),
                'total_items' => $events->total(),
            ],
            'filters' => [
                'search' => $searchQuery !== '' ? $searchQuery : null,
                'status' => $status,
                'reason' => $reason,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'isAdmin' => $isAdmin,
            'statuses' => $this->statuses(),
            'reasons' => StockOutReason::labels(),
            // This user's open stock out (a draft or waiting for approval), if any.
            'openStatus' => StockEvent::where('draft_type', StockEvent::draftKey(StockEventType::STOCK_OUT, $user->id))
                ->value('status'),
            'success' => session('success'),
        ]);
    }

    /**
     * Start a draft, or open this user's open stock out.
     */
    public function store(Request $request, StockOutService $service): RedirectResponse
    {
        return redirect()->route('stock-outs.show', $service->draftFor($request->user()));
    }

    public function show(Request $request, StockEvent $stockEvent, StockOutService $service): Response
    {
        $this->ensureVisible($stockEvent, $request);
        $isAdmin = $request->user()->role === UserRole::ADMIN;

        $stockEvent->load([
            'user:id,name',
            'reviewRequester:id,name',
            'items.product:id,name,unit,status',
            'items.batch:id,stock,purchase_price',
        ]);
        $open = $stockEvent->isOpen();

        $items = $stockEvent->items
            ->sortBy(fn (StockEventItem $item) => [mb_strtolower((string) $item->product?->name), $item->expire_date ?? '9999-12-31', $item->id])
            ->map(function (StockEventItem $item) use ($isAdmin, $open) {
                $data = $item->only(['id', 'product_id', 'product_batch_id', 'batch_number', 'expire_date', 'quantity', 'note']) + [
                    'product' => $item->product?->only(['id', 'name', 'unit', 'status']),
                    // The batch's stock now, while the event can still change.
                    'batch_stock' => $open ? (int) ($item->batch->stock ?? 0) : null,
                ];

                if (! $isAdmin) {
                    return $data;
                }

                $price = (float) ($open ? ($item->batch->purchase_price ?? 0) : ($item->purchase_price ?? 0));

                return $data + [
                    'purchase_price' => $price,
                    'subtotal' => $price * $item->quantity,
                ];
            })
            ->values();

        $summary = $service->summary($stockEvent);

        return Inertia::render('StockOuts/Show', [
            'event' => $stockEvent->only([
                'id', 'number', 'reason', 'status', 'event_date', 'note', 'completed_at',
                'review_requested_at', 'review_note',
            ]) + [
                'disposal' => $stockEvent->disposal,
                // Empty when the destruction report can be printed.
                'report_missing' => $stockEvent->stockOutReason() === StockOutReason::DISPOSAL
                    ? $stockEvent->disposalReportMissing()
                    : [],
                'user' => $stockEvent->user?->only(['id', 'name']),
                'review_requester' => $stockEvent->reviewRequester?->name,
                'items' => $items,
            ],
            'summary' => $isAdmin ? $summary : array_diff_key($summary, ['value' => true]),
            'isAdmin' => $isAdmin,
            'statuses' => $this->statuses(),
            'reasons' => StockOutReason::labels(),
            // Prefills the responsible pharmacist of a new destruction report.
            'lastDisposal' => $open ? $this->lastDisposal() : null,
            'maxWitnesses' => self::MAX_WITNESSES,
            'success' => session('success'),
        ]);
    }

    /**
     * The batches with stock of a product, in the order sales take them
     * (FEFO), for the batch picker. Batches already in the event are marked.
     */
    public function batches(Request $request, StockEvent $stockEvent, Product $product): JsonResponse
    {
        $this->ensureVisible($stockEvent, $request);

        $taken = $stockEvent->items()->pluck('product_batch_id')->filter()->flip();

        $batches = ProductBatch::where('product_id', $product->id)
            ->where('stock', '>', 0)
            ->fefo()
            ->get(['id', 'batch_number', 'expire_date', 'stock'])
            ->map(fn (ProductBatch $batch) => [
                'id' => $batch->id,
                'batch_number' => $batch->batch_number,
                'expire_date' => $batch->expire_date,
                'stock' => (int) $batch->stock,
                'in_event' => $taken->has($batch->id),
            ]);

        return response()->json($batches);
    }

    /**
     * Save the header: date, reason, note and (for a destruction) its details.
     */
    public function update(Request $request, StockEvent $stockEvent, StockOutService $service): RedirectResponse
    {
        $this->ensureVisible($stockEvent, $request);

        $data = $request->validate([
            'event_date' => 'required|date|before_or_equal:today',
            'reason' => ['nullable', Rule::enum(StockOutReason::class)],
            'note' => 'nullable|string|max:255',
            'disposal' => 'nullable|array',
            'disposal.method' => 'nullable|string|max:100',
            'disposal.place' => 'nullable|string|max:150',
            'disposal.pharmacist_name' => 'nullable|string|max:100',
            'disposal.pharmacist_license' => 'nullable|string|max:64',
            'disposal.witnesses' => 'nullable|array|max:'.self::MAX_WITNESSES,
            'disposal.witnesses.*.name' => 'nullable|string|max:100',
            'disposal.witnesses.*.position' => 'nullable|string|max:100',
        ], [
            'event_date.required' => 'Tanggal tidak boleh kosong',
            'event_date.date' => 'Tanggal tidak valid',
            'event_date.before_or_equal' => 'Tanggal tidak boleh di masa depan',
            'reason.enum' => 'Alasan tidak dikenal',
            'note.max' => 'Catatan maksimal 255 karakter',
            'disposal.method.max' => 'Cara pemusnahan maksimal 100 karakter',
            'disposal.place.max' => 'Tempat pemusnahan maksimal 150 karakter',
            'disposal.pharmacist_name.max' => 'Nama apoteker maksimal 100 karakter',
            'disposal.pharmacist_license.max' => 'Nomor SIPA maksimal 64 karakter',
            'disposal.witnesses.max' => 'Saksi maksimal '.self::MAX_WITNESSES.' orang',
            'disposal.witnesses.*.name.max' => 'Nama saksi maksimal 100 karakter',
            'disposal.witnesses.*.position.max' => 'Jabatan saksi maksimal 100 karakter',
        ]);

        if (isset($data['disposal'])) {
            $data['disposal'] = $this->cleanDisposal($data['disposal']);
        }

        $service->updateHeader($stockEvent, $data, $request->user());

        return redirect()->back()->with('success', 'Data barang keluar disimpan');
    }

    public function storeItem(Request $request, StockEvent $stockEvent, StockOutService $service): RedirectResponse
    {
        $this->ensureVisible($stockEvent, $request);

        $data = $request->validate([
            'product_batch_id' => 'required|integer|exists:product_batches,id',
            'quantity' => 'nullable|integer|min:1|max:65535',
            'note' => 'nullable|string|max:255',
        ], [
            'product_batch_id.required' => 'Pilih batch terlebih dahulu',
            'product_batch_id.exists' => 'Batch tidak ditemukan',
            'quantity.integer' => 'Jumlah harus berupa angka bulat',
            'quantity.min' => 'Jumlah minimal 1',
            'quantity.max' => 'Jumlah maksimal 65.535',
            'note.max' => 'Catatan maksimal 255 karakter',
        ]);

        $service->addBatch(
            $stockEvent,
            ProductBatch::findOrFail($data['product_batch_id']),
            $request->user(),
            isset($data['quantity']) ? (int) $data['quantity'] : null,
            $data['note'] ?? null,
        );

        return redirect()->back()->with('success', 'Batch ditambahkan');
    }

    /**
     * From the expiry monitor: put the chosen batches, with all their stock,
     * into this user's stock out for destruction, then open it.
     */
    public function addForDisposal(Request $request, StockOutService $service): RedirectResponse
    {
        $data = $request->validate([
            'batch_ids' => 'required|array|min:1|max:100',
            'batch_ids.*' => 'integer|distinct',
        ], [
            'batch_ids.required' => 'Pilih minimal satu batch',
            'batch_ids.max' => 'Maksimal 100 batch sekaligus',
        ]);

        ['event' => $event, 'added' => $added, 'skipped' => $skipped] = $service->addForDisposal($request->user(), $data['batch_ids']);

        $message = $added > 0
            ? $added.' batch ditambahkan untuk dimusnahkan'
            : 'Tidak ada batch baru yang ditambahkan';

        if ($skipped > 0) {
            $message .= ' ('.$skipped.' dilewati: sudah di daftar atau stoknya habis)';
        }

        return redirect()->route('stock-outs.show', $event)->with('success', $message);
    }

    public function updateItem(Request $request, StockEvent $stockEvent, StockEventItem $item, StockOutService $service): RedirectResponse
    {
        $this->ensureVisible($stockEvent, $request);
        abort_unless($item->stock_event_id === $stockEvent->id, 404);

        $data = $request->validate([
            'quantity' => 'required|integer|min:1|max:65535',
            'note' => 'nullable|string|max:255',
        ], [
            'quantity.required' => 'Jumlah tidak boleh kosong',
            'quantity.integer' => 'Jumlah harus berupa angka bulat',
            'quantity.min' => 'Jumlah minimal 1',
            'quantity.max' => 'Jumlah maksimal 65.535',
            'note.max' => 'Catatan maksimal 255 karakter',
        ]);

        $service->updateItem($item, (int) $data['quantity'], $data['note'] ?? null, $request->user());

        return redirect()->back()->with('success', 'Batch diperbarui');
    }

    public function destroyItem(Request $request, StockEvent $stockEvent, StockEventItem $item, StockOutService $service): RedirectResponse
    {
        $this->ensureVisible($stockEvent, $request);
        abort_unless($item->stock_event_id === $stockEvent->id, 404);

        $service->removeItem($item, $request->user());

        return redirect()->back()->with('success', 'Batch dihapus dari daftar');
    }

    /**
     * Hand the stock out to an admin for approval.
     */
    public function submit(Request $request, StockEvent $stockEvent, StockOutService $service): RedirectResponse
    {
        $this->ensureVisible($stockEvent, $request);
        $service->submit($stockEvent, $request->user());

        return redirect()->back()->with('success', 'Barang keluar diajukan, menunggu persetujuan admin');
    }

    /**
     * Admin only: send a submitted stock out back to its cashier.
     */
    public function returnToSubmitter(Request $request, StockEvent $stockEvent, StockOutService $service): RedirectResponse
    {
        $this->ensureStockOut($stockEvent);

        $note = $request->validate(
            ['review_note' => 'nullable|string|max:255'],
            ['review_note.max' => 'Catatan maksimal 255 karakter'],
        )['review_note'] ?? null;

        $service->returnToSubmitter($stockEvent, $request->user(), $note);

        return redirect()->back()->with('success', 'Barang keluar dikembalikan ke '.($stockEvent->user->name ?? 'kasir'));
    }

    /**
     * Admin only: take the stock out of the batches.
     */
    public function complete(Request $request, StockEvent $stockEvent, StockOutService $service): RedirectResponse
    {
        $this->ensureStockOut($stockEvent);
        $service->complete($stockEvent, $request->user());

        return redirect()->back()->with('success', 'Barang keluar selesai, stok sudah dikurangi');
    }

    /**
     * An admin cancels any open stock out; a cashier only their own draft
     * (not once it is submitted).
     */
    public function cancel(Request $request, StockEvent $stockEvent, StockOutService $service): RedirectResponse
    {
        $this->ensureVisible($stockEvent, $request);

        if ($request->user()->role !== UserRole::ADMIN && ! $stockEvent->isDraft()) {
            throw ValidationException::withMessages(['event' => 'Barang keluar yang sudah diajukan hanya bisa dibatalkan oleh admin.']);
        }

        $service->cancel($stockEvent, $request->user());

        return redirect()->route('stock-outs.index')->with('success', 'Barang keluar '.$stockEvent->number.' dibatalkan');
    }

    /**
     * The destruction report as a printable page (opens the print dialog).
     */
    public function disposalReport(Request $request, StockEvent $stockEvent, DisposalReportRenderer $renderer): HttpResponse
    {
        $this->ensureDisposalReport($stockEvent, $request);

        return response($renderer->html($stockEvent, $request->user()), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * The destruction report as an A4 PDF download.
     */
    public function disposalReportPdf(Request $request, StockEvent $stockEvent, DisposalReportRenderer $renderer): HttpResponse
    {
        $this->ensureDisposalReport($stockEvent, $request);

        return response($renderer->pdf($stockEvent, $request->user()), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$renderer->filename($stockEvent).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Only a destruction has a report, and a cancelled one none. An open one
     * prints as a draft (e.g. to be signed at the destruction). The place,
     * pharmacist and witnesses must be filled in first.
     */
    private function ensureDisposalReport(StockEvent $stockEvent, Request $request): void
    {
        $this->ensureVisible($stockEvent, $request);

        abort_unless(
            $stockEvent->stockOutReason() === StockOutReason::DISPOSAL
                && $stockEvent->status !== StockEventStatus::CANCELLED->value,
            404,
        );

        $missing = $stockEvent->disposalReportMissing();

        abort_if(
            $missing !== [],
            422,
            'Berita acara belum bisa dicetak. Lengkapi dulu: '.implode(', ', $missing).'.',
        );
    }

    /**
     * The responsible pharmacist of the latest completed destruction.
     *
     * @return array{pharmacist_name: ?string, pharmacist_license: ?string}|null
     */
    private function lastDisposal(): ?array
    {
        $disposal = StockEvent::where('type', StockEventType::STOCK_OUT->value)
            ->where('reason', StockOutReason::DISPOSAL->value)
            ->where('status', StockEventStatus::COMPLETED->value)
            ->whereNotNull('disposal')
            ->latest('completed_at')
            ->latest('id')
            ->value('disposal');

        $disposal = is_string($disposal) ? json_decode($disposal, true) : $disposal;

        if (! is_array($disposal) || blank($disposal['pharmacist_name'] ?? null)) {
            return null;
        }

        return [
            'pharmacist_name' => $disposal['pharmacist_name'],
            'pharmacist_license' => $disposal['pharmacist_license'] ?? null,
        ];
    }

    /**
     * Trimmed destruction details, without empty witness rows.
     *
     * @param  array<string, mixed>  $disposal
     * @return array<string, mixed>
     */
    private function cleanDisposal(array $disposal): array
    {
        $text = fn ($value) => is_string($value) && trim($value) !== '' ? trim($value) : null;

        return [
            'method' => $text($disposal['method'] ?? null),
            'place' => $text($disposal['place'] ?? null),
            'pharmacist_name' => $text($disposal['pharmacist_name'] ?? null),
            'pharmacist_license' => $text($disposal['pharmacist_license'] ?? null),
            'witnesses' => collect($disposal['witnesses'] ?? [])
                ->map(fn ($witness) => [
                    'name' => $text($witness['name'] ?? null),
                    'position' => $text($witness['position'] ?? null),
                ])
                ->filter(fn ($witness) => $witness['name'] !== null)
                ->values()
                ->all(),
        ];
    }

    /**
     * "In review" belongs to stock opname.
     *
     * @return array<string, string>
     */
    private function statuses(): array
    {
        return array_diff_key(StockEventStatus::labels(), [StockEventStatus::IN_REVIEW->value => true]);
    }

    /**
     * @param  array<string, string>  $options
     */
    private function option(mixed $value, array $options): ?string
    {
        return is_string($value) && array_key_exists($value, $options) ? $value : null;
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
     * A cashier may only open their own stock outs: another user's is "not
     * found", so its existence is not revealed. An admin may open any.
     */
    private function ensureVisible(StockEvent $stockEvent, Request $request): void
    {
        $this->ensureStockOut($stockEvent);

        $user = $request->user();

        abort_unless($user->role === UserRole::ADMIN || $stockEvent->user_id === $user->id, 404);
    }

    private function ensureStockOut(StockEvent $stockEvent): void
    {
        abort_unless($stockEvent->type === StockEventType::STOCK_OUT->value, 404);
    }
}
