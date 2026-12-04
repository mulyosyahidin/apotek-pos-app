<?php

namespace App\Http\Requests\Setting;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTelegramSettingRequest extends FormRequest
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
            'bot_token' => ['nullable', 'string', 'max:255', 'regex:/^\d+:[A-Za-z0-9_-]+$/'],
            'chat_id' => ['required', 'string', 'max:64', 'regex:/^(-?\d+|@[A-Za-z0-9_]{5,})$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'bot_token.regex' => 'Format token bot tidak valid (contoh: 123456789:ABCdef...).',
            'chat_id.required' => 'Chat ID tidak boleh kosong.',
            'chat_id.regex' => 'Chat ID harus berupa angka (misalnya -1001234567890) atau @username channel.',
        ];
    }
}
