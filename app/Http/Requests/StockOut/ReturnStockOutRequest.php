<?php

namespace App\Http\Requests\StockOut;

use App\Http\Concerns\GuardsStockOut;
use App\Models\StockEvent;
use Illuminate\Foundation\Http\FormRequest;

class ReturnStockOutRequest extends FormRequest
{
    use GuardsStockOut;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Checked before the input: other event types are "not found" here.
     */
    protected function prepareForValidation(): void
    {
        /** @var StockEvent $stockEvent */
        $stockEvent = $this->route('stockEvent');

        $this->ensureStockOut($stockEvent);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['review_note' => 'nullable|string|max:255'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['review_note.max' => 'Catatan maksimal 255 karakter'];
    }
}
