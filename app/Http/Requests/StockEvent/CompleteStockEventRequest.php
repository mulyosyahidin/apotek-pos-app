<?php

namespace App\Http\Requests\StockEvent;

use App\Http\Concerns\GuardsStockReceipt;
use App\Models\StockEvent;
use Illuminate\Foundation\Http\FormRequest;

class CompleteStockEventRequest extends FormRequest
{
    use GuardsStockReceipt;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Checked before the input: other event types are "not found" here.
     */
    protected function prepareForValidation(): void
    {
        /** @var StockEvent $stockEvent */
        $stockEvent = $this->route('stockEvent');

        $this->ensureReceipt($stockEvent);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'purchase_prices' => 'nullable|array',
            'purchase_prices.*' => 'required|numeric|min:0|max:9999999999999',
            'sell_prices' => 'nullable|array',
            'sell_prices.*' => 'nullable|numeric|gt:0|max:9999999999999',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'purchase_prices.*.required' => 'Harga beli tidak boleh kosong',
            'purchase_prices.*.numeric' => 'Harga beli harus berupa angka',
            'purchase_prices.*.min' => 'Harga beli minimal 0',
            'sell_prices.*.numeric' => 'Harga jual harus berupa angka',
            'sell_prices.*.gt' => 'Harga jual harus lebih dari 0',
        ];
    }
}
