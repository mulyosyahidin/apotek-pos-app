<?php

namespace App\Http\Requests\StockEvent;

class StoreStockEventItemRequest extends StockEventItemRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'product_id' => 'required|exists:products,id,deleted_at,NULL',
            ...parent::rules(),
        ];
    }
}
