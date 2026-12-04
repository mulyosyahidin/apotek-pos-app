<?php

namespace App\Http\Requests\StockEvent;

use App\Enums\UserRole;
use App\Http\Concerns\GuardsStockReceipt;
use App\Models\Product;
use App\Models\StockEvent;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A line of a goods receipt: the fields shared by adding and changing one.
 */
abstract class StockEventItemRequest extends FormRequest
{
    use GuardsStockReceipt;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Checked before the input, so another user's receipt stays "not found"
     * and a closed one reports that instead of input errors.
     */
    protected function prepareForValidation(): void
    {
        /** @var StockEvent $stockEvent */
        $stockEvent = $this->route('stockEvent');

        $this->ensureVisible($stockEvent, $this);
        $this->ensureEditable($stockEvent, $this);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // Prices are the admin's: a cashier sends none (the admin fills in the
        // purchase price when approving).
        $isAdmin = $this->user()->role === UserRole::ADMIN;

        return [
            // A package of the product, or empty for its base unit; checked
            // against the product by the controller.
            'product_unit_id' => 'nullable|integer',
            'batch_number' => 'required|string|max:32',
            'expire_date' => 'nullable|date|after:today',
            'quantity' => 'required|integer|min:1|max:'.Product::MAX_STOCK,
            'purchase_price' => $isAdmin ? 'required|numeric|min:0|max:9999999999999' : 'prohibited',
            // A sell price of 0 would give the product away, so it is refused.
            'sell_price' => $isAdmin ? 'nullable|numeric|gt:0|max:9999999999999' : 'prohibited',
            'type_sell_prices' => $isAdmin ? 'nullable|array' : 'prohibited',
            'type_sell_prices.*' => 'nullable|numeric|gt:0|max:9999999999999',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'purchase_price.prohibited' => 'Harga beli diisi oleh admin saat menyetujui penerimaan',
            'sell_price.prohibited' => 'Harga jual diatur oleh admin',
            'product_id.required' => 'Pilih produk terlebih dahulu',
            'product_id.exists' => 'Produk tidak ditemukan',
            'product_unit_id.integer' => 'Satuan tidak valid',
            'batch_number.required' => 'Nomor batch tidak boleh kosong',
            'batch_number.max' => 'Nomor batch maksimal 32 karakter',
            'expire_date.date' => 'Tanggal kedaluwarsa tidak valid',
            'expire_date.after' => 'Tanggal kedaluwarsa harus setelah hari ini',
            'quantity.required' => 'Jumlah tidak boleh kosong',
            'quantity.integer' => 'Jumlah harus berupa angka bulat',
            'quantity.min' => 'Jumlah minimal 1',
            'quantity.max' => 'Jumlah maksimal '.number_format(Product::MAX_STOCK, 0, ',', '.'),
            'purchase_price.required' => 'Harga beli tidak boleh kosong',
            'purchase_price.numeric' => 'Harga beli harus berupa angka',
            'purchase_price.min' => 'Harga beli minimal 0',
            'sell_price.numeric' => 'Harga jual harus berupa angka',
            'sell_price.gt' => 'Harga jual harus lebih dari 0',
            'type_sell_prices.prohibited' => 'Harga jual diatur oleh admin',
            'type_sell_prices.array' => 'Format harga jual tidak valid',
            'type_sell_prices.*.numeric' => 'Harga jual harus berupa angka',
            'type_sell_prices.*.gt' => 'Harga jual harus lebih dari 0',
        ];
    }
}
