<?php

namespace App\Http\Requests\Unit;

use App\Models\Unit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Used by store and update; on update the record itself is left out of the
 * unique name check.
 */
class UnitRequest extends FormRequest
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
        /** @var Unit|null $unit */
        $unit = $this->route('unit');

        return [
            'name' => [
                'required',
                'string',
                'max:30',
                Rule::unique('units', 'name')->ignore($unit?->id),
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
            'name.max' => 'Nama maksimal 30 karakter',
            'name.unique' => 'Nama satuan sudah dipakai',

            'is_active.required' => 'Status tidak boleh kosong',
            'is_active.boolean' => 'Status tidak valid',

            'sort_order.required' => 'Urutan tidak boleh kosong',
            'sort_order.integer' => 'Urutan harus berupa angka bulat',
            'sort_order.min' => 'Urutan minimal 0',
            'sort_order.max' => 'Urutan maksimal 65535',
        ];
    }
}
