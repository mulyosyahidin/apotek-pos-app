<?php

namespace App\Http\Requests\PurchaseOrder;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Mark an order as sent to the supplier, on the date of its order letter.
 */
class OrderPurchaseOrderRequest extends FormRequest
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
        return [
            'order_date' => 'required|date_format:Y-m-d|before_or_equal:today',
            // Who signs the order letter; checked to be active by the service.
            'pharmacist_id' => 'nullable|integer|exists:pharmacists,id',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'order_date.required' => 'Tanggal pemesanan tidak boleh kosong',
            'order_date.date_format' => 'Tanggal pemesanan tidak valid',
            'order_date.before_or_equal' => 'Tanggal pemesanan tidak boleh setelah hari ini',
            'pharmacist_id.integer' => 'Apoteker tidak valid',
            'pharmacist_id.exists' => 'Apoteker tidak ditemukan',
        ];
    }
}
