<?php

namespace App\Http\Requests\Expiry;

use App\Enums\BatchReturnStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FollowUpBatchRequest extends FormRequest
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
            'batch_ids.*' => 'integer|distinct|exists:product_batches,id',
            'return_status' => ['nullable', Rule::in(BatchReturnStatus::values())],
            'return_note' => 'nullable|string|max:255',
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
            'batch_ids.*.exists' => 'Batch tidak ditemukan',
            'return_status.in' => 'Status tindak lanjut tidak valid',
            'return_note.max' => 'Catatan maksimal 255 karakter',
        ];
    }
}
