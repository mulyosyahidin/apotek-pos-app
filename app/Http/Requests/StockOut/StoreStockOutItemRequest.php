<?php

namespace App\Http\Requests\StockOut;

use App\Http\Concerns\GuardsStockOut;
use App\Models\StockEvent;
use Illuminate\Foundation\Http\FormRequest;

class StoreStockOutItemRequest extends FormRequest
{
    use GuardsStockOut;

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
        return [
            'product_batch_id' => 'required|integer|exists:product_batches,id',
            'quantity' => 'nullable|integer|min:1|max:65535',
            'note' => 'nullable|string|max:255',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'product_batch_id.required' => 'Pilih batch terlebih dahulu',
            'product_batch_id.exists' => 'Batch tidak ditemukan',
            'quantity.integer' => 'Jumlah harus berupa angka bulat',
            'quantity.min' => 'Jumlah minimal 1',
            'quantity.max' => 'Jumlah maksimal 65.535',
            'note.max' => 'Catatan maksimal 255 karakter',
        ];
    }
}
