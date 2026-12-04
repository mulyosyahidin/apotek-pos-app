<?php

namespace App\Http\Requests\Setting;

use App\Enums\OpnameSalesBlock;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStockOpnameSettingRequest extends FormRequest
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
            'sales_block' => ['required', Rule::enum(OpnameSalesBlock::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sales_block.required' => 'Pilih aturan penjualan selama stok opname.',
            'sales_block.enum' => 'Pilihan tidak valid.',
        ];
    }
}
