<?php

namespace App\Http\Requests\StockOpname;

use App\Http\Concerns\GuardsStockOpname;
use App\Models\StockEvent;
use Illuminate\Foundation\Http\FormRequest;

class ReturnStockOpnameRequest extends FormRequest
{
    use GuardsStockOpname;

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

        $this->ensureOpname($stockEvent);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'review_note' => 'nullable|string|max:255',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'review_note.max' => 'Catatan maksimal 255 karakter',
        ];
    }
}
