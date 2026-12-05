<?php

namespace App\Http\Requests\StockEvent;

use App\Http\Concerns\GuardsStockReceipt;
use App\Models\StockEvent;
use Illuminate\Foundation\Http\FormRequest;

class UpdateStockEventRequest extends FormRequest
{
    use GuardsStockReceipt;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Checked before the input, so another user's receipt stays "not found"
     * and a closed one reports that instead of input errors.
     */
    protected function prepareForValidation(): void
    {
        /** @var StockEvent $stockEvent */
        $stockEvent = $this->route('stockEvent');

        $this->ensureVisible($stockEvent, $this);
        $this->ensureEditable($stockEvent, $this);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'supplier_id' => 'nullable|exists:suppliers,id,deleted_at,NULL',
            // The purchase order received; its supplier replaces supplier_id.
            'purchase_order_id' => 'nullable|integer|exists:purchase_orders,id',
            'reference_number' => 'nullable|string|max:64',
            'event_date' => 'required|date|before_or_equal:today',
            'note' => 'nullable|string|max:255',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'supplier_id.exists' => 'Supplier tidak ditemukan',
            'purchase_order_id.integer' => 'Pemesanan tidak valid',
            'purchase_order_id.exists' => 'Pemesanan tidak ditemukan',
            'reference_number.max' => 'Nomor faktur maksimal 64 karakter',
            'event_date.required' => 'Tanggal penerimaan tidak boleh kosong',
            'event_date.date' => 'Tanggal penerimaan tidak valid',
            'event_date.before_or_equal' => 'Tanggal penerimaan tidak boleh di masa depan',
            'note.max' => 'Catatan maksimal 255 karakter',
        ];
    }
}
