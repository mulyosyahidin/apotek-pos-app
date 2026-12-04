<?php

namespace App\Http\Requests\Setting;

use App\Services\ExpiryMonitor;
use Illuminate\Foundation\Http\FormRequest;

class UpdateExpirySettingRequest extends FormRequest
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
            'default_return_days' => 'required|integer|min:0|max:'.ExpiryMonitor::MAX_RETURN_DAYS,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'default_return_days.required' => 'Default batas retur tidak boleh kosong.',
            'default_return_days.integer' => 'Default batas retur harus berupa angka bulat.',
            'default_return_days.min' => 'Default batas retur minimal 0 hari.',
            'default_return_days.max' => 'Default batas retur maksimal '.ExpiryMonitor::MAX_RETURN_DAYS.' hari.',
        ];
    }
}
