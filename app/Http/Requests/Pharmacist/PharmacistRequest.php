<?php

namespace App\Http\Requests\Pharmacist;

use App\Models\Pharmacist;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Used by store and update; on update the record itself is left out of the
 * unique license number check.
 */
class PharmacistRequest extends FormRequest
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
        /** @var Pharmacist|null $pharmacist */
        $pharmacist = $this->route('pharmacist');

        return [
            'name' => 'required|string|max:100',
            'license_number' => [
                'required',
                'string',
                'max:64',
                Rule::unique('pharmacists', 'license_number')->ignore($pharmacist?->id),
            ],
            'license_expires_at' => 'nullable|date',
            'phone_number' => 'nullable|string|max:16',
            'is_responsible' => 'required|boolean',
            // The responsible pharmacist must be active.
            'is_active' => [
                'required',
                'boolean',
                Rule::when($this->boolean('is_responsible'), 'accepted'),
            ],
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
            'name.max' => 'Nama maksimal 100 karakter',

            'license_number.required' => 'Nomor SIPA tidak boleh kosong',
            'license_number.string' => 'Nomor SIPA harus berupa teks',
            'license_number.max' => 'Nomor SIPA maksimal 64 karakter',
            'license_number.unique' => 'Nomor SIPA sudah dipakai apoteker lain',

            'license_expires_at.date' => 'Tanggal berlaku SIPA harus berupa tanggal yang valid',

            'phone_number.string' => 'Nomor telepon harus berupa teks',
            'phone_number.max' => 'Nomor telepon maksimal 16 karakter',

            'is_responsible.required' => 'Peran tidak boleh kosong',
            'is_responsible.boolean' => 'Peran tidak valid',

            'is_active.required' => 'Status tidak boleh kosong',
            'is_active.boolean' => 'Status tidak valid',
            'is_active.accepted' => 'Apoteker penanggung jawab harus aktif',
        ];
    }
}
