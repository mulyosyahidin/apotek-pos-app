<?php

namespace App\Http\Requests\StockOut;

use App\Http\Concerns\GuardsStockOut;
use App\Models\Product;
use App\Models\StockEvent;
use App\Models\StockEventItem;
use Illuminate\Foundation\Http\FormRequest;

class UpdateStockOutItemRequest extends FormRequest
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
        /** @var StockEventItem $item */
        $item = $this->route('item');

        $this->ensureVisible($stockEvent, $this);
        abort_unless($item->stock_event_id === $stockEvent->id, 404);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'quantity' => 'required|integer|min:1|max:'.Product::MAX_STOCK,
            'note' => 'nullable|string|max:255',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'quantity.required' => 'Jumlah tidak boleh kosong',
            'quantity.integer' => 'Jumlah harus berupa angka bulat',
            'quantity.min' => 'Jumlah minimal 1',
            'quantity.max' => 'Jumlah maksimal '.number_format(Product::MAX_STOCK, 0, ',', '.'),
            'note.max' => 'Catatan maksimal 255 karakter',
        ];
    }
}
