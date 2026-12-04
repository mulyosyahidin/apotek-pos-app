<?php

namespace App\Http\Requests\PaymentMethod;

use App\Models\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Used by store and update; on update the record itself is left out of the
 * unique name check.
 */
class PaymentMethodRequest extends FormRequest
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
        /** @var PaymentMethod|null $paymentMethod */
        $paymentMethod = $this->route('payment_method');

        return [
            'name' => [
                'required',
                'string',
                'max:50',
                Rule::unique('payment_methods', 'name')->ignore($paymentMethod?->id),
            ],
            'gives_change' => 'required|boolean',
            'is_default' => 'required|boolean',
            'is_active' => 'required|boolean',
            'sort_order' => 'required|integer|min:0|max:65535',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama tidak boleh kosong',
            'name.string' => 'Nama harus berupa teks',
            'name.max' => 'Nama maksimal 50 karakter',
            'name.unique' => 'Nama metode pembayaran sudah dipakai',

            'gives_change.required' => 'Pilihan kembalian tidak boleh kosong',
            'gives_change.boolean' => 'Pilihan kembalian tidak valid',

            'is_default.required' => 'Pilihan default tidak boleh kosong',
            'is_default.boolean' => 'Pilihan default tidak valid',

            'is_active.required' => 'Status tidak boleh kosong',
            'is_active.boolean' => 'Status tidak valid',

            'sort_order.required' => 'Urutan tidak boleh kosong',
            'sort_order.integer' => 'Urutan harus berupa angka bulat',
            'sort_order.min' => 'Urutan minimal 0',
            'sort_order.max' => 'Urutan maksimal 65535',
        ];
    }
}
