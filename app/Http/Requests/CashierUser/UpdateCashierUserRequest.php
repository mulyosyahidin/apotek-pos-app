<?php

namespace App\Http\Requests\CashierUser;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class UpdateCashierUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Only cashier accounts can be edited here; checked before the input so
     * any other account stays "not found".
     */
    protected function prepareForValidation(): void
    {
        /** @var User $cashier */
        $cashier = $this->route('cashier');

        abort_unless($cashier->role === UserRole::CASHIER, 404);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User $cashier */
        $cashier = $this->route('cashier');

        return [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email,'.$cashier->id,
            'password' => ['nullable', 'confirmed', Password::defaults()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama tidak boleh kosong',
            'email.required' => 'Email tidak boleh kosong',
            'email.email' => 'Format email tidak valid',
            'email.unique' => 'Email sudah digunakan',
            'password.confirmed' => 'Konfirmasi password tidak sesuai',
        ];
    }
}
