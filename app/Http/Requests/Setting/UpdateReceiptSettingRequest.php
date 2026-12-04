<?php

namespace App\Http\Requests\Setting;

use App\Enums\ReceiptPaperSize;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateReceiptSettingRequest extends FormRequest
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
            // No WEBP: the receipt PDF (Dompdf) only reliably renders PNG and JPG.
            'receipt_logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:1024'],
            'remove_receipt_logo' => ['boolean'],
            'show_print_dialog' => ['required', 'boolean'],
            'paper_size' => ['required', Rule::enum(ReceiptPaperSize::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'receipt_logo.image' => 'Logo nota harus berupa gambar.',
            'receipt_logo.mimes' => 'Logo nota harus berformat PNG atau JPG.',
            'receipt_logo.max' => 'Ukuran logo nota maksimal 1 MB.',
            'show_print_dialog.required' => 'Pilihan dialog cetak nota tidak boleh kosong.',
            'paper_size.required' => 'Pilih jenis printer nota.',
            'paper_size.enum' => 'Jenis printer nota tidak valid.',
        ];
    }
}
