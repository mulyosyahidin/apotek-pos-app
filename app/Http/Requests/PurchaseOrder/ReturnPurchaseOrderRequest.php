<?php

namespace App\Http\Requests\PurchaseOrder;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Send a submitted order back to the cashiers.
 */
class ReturnPurchaseOrderRequest extends FormRequest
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
        return ['review_note' => 'nullable|string|max:255'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['review_note.max' => 'Catatan maksimal 255 karakter'];
    }
}
