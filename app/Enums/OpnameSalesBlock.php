<?php

namespace App\Enums;

use App\Traits\EnumToArray;

/**
 * Which sales are blocked while a stock opname draft is open.
 */
enum OpnameSalesBlock: string
{
    use EnumToArray;

    case NONE = 'none';
    case PRODUCTS = 'products';
    case ALL = 'all';

    public function label(): string
    {
        return match ($this) {
            self::NONE => 'Tidak memblokir',
            self::PRODUCTS => 'Blokir produk dalam stok opname',
            self::ALL => 'Blokir semua penjualan',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::NONE => 'Kasir tetap bisa menjual semua produk. Penjualan selama stok opname tetap aman: yang diterapkan hanya selisih hitungan.',
            self::PRODUCTS => 'Produk yang ada di daftar hitung tidak bisa dijual sampai stok opname selesai atau dibatalkan. Produk lain tetap bisa dijual.',
            self::ALL => 'Kasir tidak bisa menyimpan penjualan apa pun selama stok opname berjalan. Cocok untuk stok opname menyeluruh saat toko tutup.',
        };
    }
}
