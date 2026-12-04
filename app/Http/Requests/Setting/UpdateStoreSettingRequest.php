<?php

namespace App\Http\Requests\Setting;

use Illuminate\Foundation\Http\FormRequest;

class UpdateStoreSettingRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:100'],
            'address' => ['required', 'string', 'max:255'],
            'web_logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'remove_web_logo' => ['boolean'],
            'favicon' => ['nullable', 'file', 'mimes:png,ico', 'max:512'],
            'remove_favicon' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama toko tidak boleh kosong.',
            'name.max' => 'Nama toko maksimal 100 karakter.',
            'address.required' => 'Alamat tidak boleh kosong.',
            'address.max' => 'Alamat maksimal 255 karakter.',
            'web_logo.image' => 'Logo aplikasi harus berupa gambar.',
            'web_logo.mimes' => 'Logo aplikasi harus berformat PNG, JPG, atau WEBP.',
            'web_logo.max' => 'Ukuran logo aplikasi maksimal 1 MB.',
            'favicon.file' => 'Favicon harus berupa file gambar.',
            'favicon.mimes' => 'Favicon harus berformat PNG atau ICO.',
            'favicon.max' => 'Ukuran favicon maksimal 512 KB.',
        ];
    }
}
