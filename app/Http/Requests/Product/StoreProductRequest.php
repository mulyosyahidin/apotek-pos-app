<?php

namespace App\Http\Requests\Product;

use App\Enums\ProductStatus;
use App\Enums\ProductType;
use App\Enums\ProductUnit;
use App\Http\Requests\Product\Concerns\ValidatesDrugClass;
use App\Http\Requests\Product\Concerns\ValidatesProductPrices;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
{
    use ValidatesDrugClass;
    use ValidatesProductPrices;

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
            'batch_number' => 'required|string|max:20|unique:products,batch_number',
            'pbf_number' => 'required|string|max:64|unique:products,pbf_number',
            'barcode_content' => 'nullable|string|max:64|unique:products,barcode_content',
            'name' => 'nullable|string|max:64',
            'stock' => 'required|integer|min:0',
            'unit' => 'required|string|in:'.implode(',', ProductUnit::values()),
            'type' => 'required|string|in:'.implode(',', ProductType::values()),
            'expire_date' => 'nullable|date|after:today',
            'status' => 'required|string|in:'.implode(',', ProductStatus::values()),
            'purchase_price' => 'required|numeric|min:0',
            'general_sell_price' => 'required|numeric|gt:0',
            ...$this->priceRules(),
            'supplier_id' => 'required|exists:suppliers,id,deleted_at,NULL',
            'product_group_id' => 'required|exists:product_groups,id,deleted_at,NULL',
            // Optional, and only for drugs; a new choice must be an active class.
            'drug_class_id' => [
                'nullable',
                'integer',
                'prohibited_unless:type,'.ProductType::OBAT->value,
                Rule::exists('drug_classes', 'id')->where('is_active', true),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'batch_number.required' => 'Batch number tidak boleh kosong',
            'batch_number.string' => 'Batch number harus berupa teks',
            'batch_number.max' => 'Batch number maksimal 20 karakter',
            'batch_number.unique' => 'Batch number sudah digunakan',

            'pbf_number.required' => 'Nomor PBF tidak boleh kosong',
            'pbf_number.string' => 'Nomor PBF harus berupa teks',
            'pbf_number.max' => 'Nomor PBF maksimal 64 karakter',
            'pbf_number.unique' => 'Nomor PBF sudah digunakan produk lain, gunakan PBF yang unik / berbeda',

            'barcode_content.string' => 'Isi barcode harus berupa teks',
            'barcode_content.max' => 'Isi barcode maksimal 64 karakter',
            'barcode_content.unique' => 'Isi barcode sudah digunakan, gunakan isi barcode yang unik / berbeda',

            'name.string' => 'Nama produk harus berupa teks',
            'name.max' => 'Nama produk maksimal 64 karakter',

            'stock.required' => 'Stok tidak boleh kosong',
            'stock.integer' => 'Stok harus berupa angka bulat',
            'stock.min' => 'Stok minimal 0',

            'unit.required' => 'Satuan produk tidak boleh kosong',
            'unit.string' => 'Satuan produk harus berupa teks',
            'unit.in' => 'Satuan produk tidak valid',

            'type.required' => 'Tipe produk tidak boleh kosong',
            'type.string' => 'Tipe produk harus berupa teks',
            'type.in' => 'Tipe produk tidak valid',

            'expire_date.date' => 'Tanggal kedaluwarsa harus berupa tanggal yang valid',
            'expire_date.after' => 'Tanggal kedaluwarsa harus setelah hari ini',

            'status.required' => 'Status tidak boleh kosong',
            'status.string' => 'Status harus berupa teks',
            'status.in' => 'Status tidak valid',

            'purchase_price.required' => 'Harga beli tidak boleh kosong',
            'purchase_price.numeric' => 'Harga beli harus berupa angka',
            'purchase_price.min' => 'Harga beli minimal 0',

            'general_sell_price.required' => 'Harga jual umum tidak boleh kosong',
            'general_sell_price.numeric' => 'Harga jual umum harus berupa angka',
            'general_sell_price.gt' => 'Harga jual umum harus lebih dari 0',

            ...$this->priceMessages(),

            'supplier_id.required' => 'Supplier tidak boleh kosong',
            'supplier_id.exists' => 'Supplier tidak ditemukan di database',

            'product_group_id.required' => 'Grup produk tidak boleh kosong',
            'product_group_id.exists' => 'Grup produk tidak ditemukan di database',

            ...$this->drugClassMessages(),
        ];
    }
}
