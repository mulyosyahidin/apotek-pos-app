<?php

namespace App\Http\Requests\CustomerType;

use App\Models\CustomerType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Used by store and update; on update the record itself is left out of the
 * unique name check.
 */
class CustomerTypeRequest extends FormRequest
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
        /** @var CustomerType|null $customerType */
        $customerType = $this->route('customer_type');

        return [
            'name' => [
                'required',
                'string',
                'max:50',
                Rule::unique('customer_types', 'name')->ignore($customerType?->id),
            ],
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
            'name.unique' => 'Nama tipe pembeli sudah dipakai',

            'is_active.required' => 'Status tidak boleh kosong',
            'is_active.boolean' => 'Status tidak valid',

            'sort_order.required' => 'Urutan tidak boleh kosong',
            'sort_order.integer' => 'Urutan harus berupa angka bulat',
            'sort_order.min' => 'Urutan minimal 0',
            'sort_order.max' => 'Urutan maksimal 65535',
        ];
    }
}
