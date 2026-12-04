<?php

namespace App\Http\Requests\StockOut;

use App\Enums\StockOutReason;
use App\Http\Concerns\GuardsStockOut;
use App\Models\StockEvent;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStockOutRequest extends FormRequest
{
    use GuardsStockOut;

    /** Witnesses on a destruction report. */
    public const MAX_WITNESSES = 5;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Checked before the input, so another user's stock out stays "not found".
     */
    protected function prepareForValidation(): void
    {
        /** @var StockEvent $stockEvent */
        $stockEvent = $this->route('stockEvent');

        $this->ensureVisible($stockEvent, $this);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var StockEvent $stockEvent */
        $stockEvent = $this->route('stockEvent');
        $currentPharmacistId = $stockEvent->disposal['pharmacist_id'] ?? null;

        return [
            'event_date' => 'required|date|before_or_equal:today',
            'reason' => ['nullable', Rule::enum(StockOutReason::class)],
            'note' => 'nullable|string|max:255',
            'disposal' => 'nullable|array',
            'disposal.method' => 'nullable|string|max:100',
            'disposal.place' => 'nullable|string|max:150',
            // Picked from the pharmacist master data, never typed. A new pick must
            // be active; the one already saved is accepted even if deactivated since.
            'disposal.pharmacist_id' => [
                'nullable',
                'integer',
                Rule::exists('pharmacists', 'id')->where(
                    fn ($query) => $query->where('is_active', true)->when(
                        $currentPharmacistId,
                        fn ($q) => $q->orWhere('id', $currentPharmacistId),
                    ),
                ),
            ],
            'disposal.witnesses' => 'nullable|array|max:'.self::MAX_WITNESSES,
            'disposal.witnesses.*.name' => 'nullable|string|max:100',
            'disposal.witnesses.*.position' => 'nullable|string|max:100',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'event_date.required' => 'Tanggal tidak boleh kosong',
            'event_date.date' => 'Tanggal tidak valid',
            'event_date.before_or_equal' => 'Tanggal tidak boleh di masa depan',
            'reason.enum' => 'Alasan tidak dikenal',
            'note.max' => 'Catatan maksimal 255 karakter',
            'disposal.method.max' => 'Cara pemusnahan maksimal 100 karakter',
            'disposal.place.max' => 'Tempat pemusnahan maksimal 150 karakter',
            'disposal.pharmacist_id.integer' => 'Apoteker tidak valid',
            'disposal.pharmacist_id.exists' => 'Apoteker tidak ditemukan atau sudah nonaktif',
            'disposal.witnesses.max' => 'Saksi maksimal '.self::MAX_WITNESSES.' orang',
            'disposal.witnesses.*.name.max' => 'Nama saksi maksimal 100 karakter',
            'disposal.witnesses.*.position.max' => 'Jabatan saksi maksimal 100 karakter',
        ];
    }
}
