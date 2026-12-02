<?php

namespace App\Http\Controllers;

use App\Enums\BatchReturnStatus;
use App\Enums\ExpiryGroup;
use App\Enums\UserRole;
use App\Models\ProductBatch;
use App\Models\Supplier;
use App\Services\ExpiryMonitor;
use App\Services\ExpirySettings;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ExpiryController extends Controller
{
    /** Value of the follow-up filter for batches without a follow-up. */
    private const NOT_FOLLOWED_UP = 'open';

    public function index(Request $request, ExpiryMonitor $monitor, ExpirySettings $settings)
    {
        $isAdmin = $request->user()->role === UserRole::ADMIN;
        $suppliers = Supplier::orderBy('name')->orderBy('id')->get(['id', 'name']);

        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';
        $group = $request->query('group');
        $group = in_array($group, ExpiryGroup::values(), true) ? $group : null;
        $followUp = $request->query('follow_up');
        $followUp = in_array($followUp, [self::NOT_FOLLOWED_UP, ...BatchReturnStatus::values()], true) ? $followUp : null;
        $supplier = $request->query('supplier');
        $supplierId = filter_var($supplier, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $supplier = $supplier === 'none' ? 'none' : ($supplierId && $suppliers->contains('id', $supplierId) ? (string) $supplierId : null);

        $matching = $monitor->batches()
            ->when($search !== '', fn ($rows) => $rows->filter(
                fn (array $row) => mb_stripos($row['product_name'], $search) !== false
                    || mb_stripos((string) $row['batch_number'], $search) !== false,
            ))
            ->when($supplier, fn ($rows) => $rows->filter(fn (array $row) => $supplier === 'none'
                ? $row['supplier'] === null
                : (string) ($row['supplier']['id'] ?? '') === $supplier))
            ->when($followUp, fn ($rows) => $rows->filter(
                fn (array $row) => $row['return_status'] === ($followUp === self::NOT_FOLLOWED_UP ? null : $followUp),
            ));

        // The summary follows the other filters, so each card shows what
        // clicking it will list.
        $summary = collect(ExpiryGroup::values())->mapWithKeys(function (string $value) use ($matching, $isAdmin) {
            $rows = $matching->where('group', $value);

            return [$value => [
                'count' => $rows->count(),
                'open' => $rows->whereNull('return_status')->count(),
            ] + ($isAdmin ? ['value' => $rows->sum('value')] : [])];
        });

        $rows = $group ? $matching->where('group', $group) : $matching;
        $perPage = $this->perPage();
        $totalPages = max(1, (int) ceil($rows->count() / $perPage));
        $page = min(max(1, (int) $request->query('page', 1)), $totalPages);

        $items = $rows->forPage($page, $perPage)->values();

        // Purchase prices and the money at risk are for admins only.
        if (! $isAdmin) {
            $items = $items->map(fn (array $row) => Arr::except($row, ['purchase_price', 'value']));
        }

        return Inertia::render('Expiry/Index', [
            'items' => $items,
            'meta' => [
                'current_page' => $page,
                'total_pages' => $totalPages,
                'per_page' => $perPage,
                'total_items' => $rows->count(),
            ],
            'summary' => $summary,
            'filters' => [
                'search' => $search !== '' ? $search : null,
                'group' => $group,
                'follow_up' => $followUp,
                'supplier' => $supplier,
            ],
            'groups' => ExpiryGroup::labels(),
            'returnStatuses' => BatchReturnStatus::labels(),
            'suppliers' => $suppliers,
            'undatedCount' => $monitor->undatedCount(),
            'settings' => [
                'default_return_days' => $settings->defaultReturnDays(),
                'return_due_days' => ExpiryMonitor::RETURN_DUE_DAYS,
                'upcoming_days' => ExpiryMonitor::UPCOMING_DAYS,
            ],
            'success' => session('success'),
        ]);
    }

    /**
     * Record the return follow-up of one or more batches. Stock is not changed.
     */
    public function followUp(Request $request)
    {
        $data = $request->validate([
            'batch_ids' => 'required|array|min:1|max:100',
            'batch_ids.*' => 'integer|distinct|exists:product_batches,id',
            'return_status' => ['nullable', Rule::in(BatchReturnStatus::values())],
            'return_note' => 'nullable|string|max:255',
        ], [
            'batch_ids.required' => 'Pilih minimal satu batch',
            'batch_ids.max' => 'Maksimal 100 batch sekaligus',
            'batch_ids.*.exists' => 'Batch tidak ditemukan',
            'return_status.in' => 'Status tindak lanjut tidak valid',
            'return_note.max' => 'Catatan maksimal 255 karakter',
        ]);

        $changes = [
            'return_status' => $data['return_status'] ?? null,
            'return_updated_at' => now(),
            'return_updated_by' => $request->user()->id,
        ];
        $note = $data['return_note'] ?? null;

        // For several batches an empty note keeps the note each one already has.
        if (count($data['batch_ids']) === 1 || $note !== null) {
            $changes['return_note'] = $note;
        }

        ProductBatch::whereIn('id', $data['batch_ids'])->update($changes);

        return redirect()->back()->with('success', 'Tindak lanjut '.count($data['batch_ids']).' batch disimpan');
    }
}
