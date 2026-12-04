<?php

namespace App\Http\Requests\StockOpname;

use App\Enums\UserRole;
use App\Http\Concerns\GuardsStockOpname;
use App\Models\Product;
use App\Models\StockEvent;
use Illuminate\Foundation\Http\FormRequest;

class AddStockOpnameBatchRequest extends FormRequest
{
    use GuardsStockOpname;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Checked before the input, so another user's opname stays "not found".
     */
    protected function prepareForValidation(): void
    {
        /** @var StockEvent $stockEvent */
        $stockEvent = $this->route('stockEvent');

        $this->ensureVisible($stockEvent, $this);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isAdmin = $this->user()->role === UserRole::ADMIN;

        return [
            'product_id' => 'required|integer|exists:products,id,deleted_at,NULL',
            'batch_number' => 'required|string|max:32',
            'expire_date' => 'nullable|date',
            'counted_stock' => 'required|integer|min:0|max:'.Product::MAX_STOCK,
            'purchase_price' => $isAdmin ? 'required|numeric|min:0|max:9999999999999' : 'prohibited',
            'note' => 'nullable|string|max:255',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'product_id.required' => 'Pilih produk terlebih dahulu',
            'product_id.exists' => 'Produk tidak ditemukan',
            'batch_number.required' => 'Nomor batch tidak boleh kosong',
            'batch_number.max' => 'Nomor batch maksimal 32 karakter',
            'expire_date.date' => 'Tanggal kedaluwarsa tidak valid',
            'counted_stock.required' => 'Jumlah fisik tidak boleh kosong',
            'counted_stock.integer' => 'Jumlah fisik harus berupa angka bulat',
            'counted_stock.min' => 'Jumlah fisik minimal 0',
            'counted_stock.max' => 'Jumlah fisik maksimal '.number_format(Product::MAX_STOCK, 0, ',', '.'),
            'purchase_price.required' => 'Harga beli tidak boleh kosong',
            'purchase_price.numeric' => 'Harga beli harus berupa angka',
            'purchase_price.min' => 'Harga beli minimal 0',
            'note.max' => 'Catatan maksimal 255 karakter',
        ];
    }
}
