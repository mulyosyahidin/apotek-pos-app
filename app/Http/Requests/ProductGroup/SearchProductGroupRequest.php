<?php

namespace App\Http\Requests\ProductGroup;

use Illuminate\Foundation\Http\FormRequest;

class SearchProductGroupRequest extends FormRequest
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
            'search' => 'nullable|string|min:1|max:100',
        ];
    }
}
