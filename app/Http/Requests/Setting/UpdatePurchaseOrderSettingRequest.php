<?php

namespace App\Http\Requests\Setting;

use App\Enums\PurchaseOrderNumberReset;
use App\Services\PurchaseOrderSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdatePurchaseOrderSettingRequest extends FormRequest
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
            'number_format' => 'required|string|max:'.PurchaseOrderSettings::MAX_FORMAT_LENGTH,
            'number_reset' => ['required', Rule::enum(PurchaseOrderNumberReset::class)],
        ];
    }

    /**
     * The format must fit its reset period (see PurchaseOrderSettings::formatErrors()).
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $errors = app(PurchaseOrderSettings::class)->formatErrors(
                    (string) $this->input('number_format'),
                    PurchaseOrderNumberReset::from((string) $this->input('number_reset')),
                );

                foreach ($errors as $error) {
                    $validator->errors()->add('number_format', $error);
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'number_format.required' => 'Format nomor tidak boleh kosong.',
            'number_format.max' => 'Format nomor maksimal '.PurchaseOrderSettings::MAX_FORMAT_LENGTH.' karakter.',
            'number_reset.required' => 'Pilih kapan nomor urut diulang.',
            'number_reset.enum' => 'Pilihan pengulangan nomor urut tidak valid.',
        ];
    }
}
