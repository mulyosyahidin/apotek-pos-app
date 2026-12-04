<?php

namespace App\Http\Requests\StockOut;

use Illuminate\Foundation\Http\FormRequest;

class AddDisposalBatchesRequest extends FormRequest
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
            'batch_ids' => 'required|array|min:1|max:100',
            'batch_ids.*' => 'integer|distinct',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'batch_ids.required' => 'Pilih minimal satu batch',
            'batch_ids.max' => 'Maksimal 100 batch sekaligus',
        ];
    }
}
