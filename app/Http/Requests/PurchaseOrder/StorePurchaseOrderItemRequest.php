<?php

namespace App\Http\Requests\PurchaseOrder;

class StorePurchaseOrderItemRequest extends PurchaseOrderItemRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['product_id' => 'required|integer|exists:products,id'] + parent::rules();
    }
}
