<?php

namespace App\Http\Requests\StockOpname;

use App\Http\Concerns\GuardsStockOpname;
use App\Models\StockEvent;
use Illuminate\Foundation\Http\FormRequest;

class AddStockOpnameProductsRequest extends FormRequest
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
            'scope' => 'required|in:product,supplier,all',
            'product_id' => 'required_if:scope,product|nullable|integer|exists:products,id,deleted_at,NULL',
            'supplier_id' => 'required_if:scope,supplier|nullable|integer|exists:suppliers,id,deleted_at,NULL',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'product_id.required_if' => 'Pilih produk terlebih dahulu',
            'product_id.exists' => 'Produk tidak ditemukan',
            'supplier_id.required_if' => 'Pilih supplier terlebih dahulu',
            'supplier_id.exists' => 'Supplier tidak ditemukan',
        ];
    }
}
