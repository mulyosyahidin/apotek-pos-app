<?php

namespace App\Http\Requests\PurchaseOrder;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The note of an order.
 */
class UpdatePurchaseOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['note' => 'nullable|string|max:255'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['note.max' => 'Catatan maksimal 255 karakter'];
    }
}
