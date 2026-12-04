<?php

namespace App\Http\Requests\StockEvent;

use App\Enums\StockEventType;
use Illuminate\Foundation\Http\FormRequest;

class StoreStockEventRequest extends FormRequest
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
            'type' => 'required|in:'.StockEventType::RECEIPT->value,
        ];
    }
}
