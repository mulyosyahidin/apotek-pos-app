<?php

namespace App\Http\Requests\PurchaseOrder;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Close an order the rest of the goods will not come for.
 */
class ClosePurchaseOrderRequest extends FormRequest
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
        return ['close_note' => 'nullable|string|max:255'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['close_note.max' => 'Alasan maksimal 255 karakter'];
    }
}
