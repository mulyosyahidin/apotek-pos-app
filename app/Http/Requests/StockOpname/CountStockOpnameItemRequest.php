<?php

namespace App\Http\Requests\StockOpname;

use App\Http\Concerns\GuardsStockOpname;
use App\Models\Product;
use App\Models\StockEvent;
use App\Models\StockOpnameItem;
use Illuminate\Foundation\Http\FormRequest;

class CountStockOpnameItemRequest extends FormRequest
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
        /** @var StockOpnameItem $item */
        $item = $this->route('item');

        $this->ensureLine($stockEvent, $item, $this);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'counted_stock' => 'required|integer|min:0|max:'.Product::MAX_STOCK,
            'note' => 'nullable|string|max:255',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'counted_stock.required' => 'Jumlah fisik tidak boleh kosong',
            'counted_stock.integer' => 'Jumlah fisik harus berupa angka bulat',
            'counted_stock.min' => 'Jumlah fisik minimal 0',
            'counted_stock.max' => 'Jumlah fisik maksimal '.number_format(Product::MAX_STOCK, 0, ',', '.'),
            'note.max' => 'Catatan maksimal 255 karakter',
        ];
    }
}
