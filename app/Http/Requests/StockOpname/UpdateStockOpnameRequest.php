<?php

namespace App\Http\Requests\StockOpname;

use App\Http\Concerns\GuardsStockOpname;
use App\Models\StockEvent;
use Illuminate\Foundation\Http\FormRequest;

class UpdateStockOpnameRequest extends FormRequest
{
    use GuardsStockOpname;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Checked before the input, so another user's opname stays "not found".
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
        return [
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
            'event_date.required' => 'Tanggal stok opname tidak boleh kosong',
            'event_date.date' => 'Tanggal stok opname tidak valid',
            'event_date.before_or_equal' => 'Tanggal stok opname tidak boleh di masa depan',
            'note.max' => 'Catatan maksimal 255 karakter',
        ];
    }
}
