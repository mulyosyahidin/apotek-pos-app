<?php

namespace App\Http\Requests\Supplier;

use App\Enums\SupplierStatus;
use App\Services\ExpiryMonitor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSupplierRequest extends FormRequest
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
            'name' => 'required|string|max:96',
            'address' => 'nullable|string|max:255',
            'phone_number' => 'nullable|string|max:16',
            'email' => 'nullable|string|email|max:100',
            'province_id' => 'nullable|exists:provinces,id',
            'regency_id' => 'nullable|exists:regencies,id',
            'return_days_before_expiry' => 'nullable|integer|min:0|max:'.ExpiryMonitor::MAX_RETURN_DAYS,
            'status' => ['sometimes', 'required', Rule::enum(SupplierStatus::class)],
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
            'name.max' => 'Nama maksimal 96 karakter',

            'address.string' => 'Alamat harus berupa teks',
            'address.max' => 'Alamat maksimal 255 karakter',

            'phone_number.string' => 'Nomor telepon harus berupa teks',
            'phone_number.max' => 'Nomor telepon maksimal 16 karakter',

            'email.string' => 'Email harus berupa teks',
            'email.email' => 'Format email tidak valid',
            'email.max' => 'Email maksimal 100 karakter',

            'return_days_before_expiry.integer' => 'Batas retur harus berupa angka bulat',
            'return_days_before_expiry.min' => 'Batas retur minimal 0 hari',
            'return_days_before_expiry.max' => 'Batas retur maksimal '.ExpiryMonitor::MAX_RETURN_DAYS.' hari',

            'province_id.exists' => 'Provinsi tidak ditemukan di database',
            'regency_id.exists' => 'Kabupaten/Kota tidak ditemukan di database',

            'status.required' => 'Status tidak boleh kosong',
            'status.enum' => 'Status yang dipilih tidak valid',
        ];
    }
}
