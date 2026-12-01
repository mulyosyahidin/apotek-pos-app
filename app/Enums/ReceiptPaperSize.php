<?php

namespace App\Enums;

use App\Traits\EnumToArray;

/**
 * The receipt printer at the cashier, which decides the receipt layout.
 */
enum ReceiptPaperSize: string
{
    use EnumToArray;

    case THERMAL_80 = 'thermal-80';
    case THERMAL_58 = 'thermal-58';
    case A4_A5 = 'a4-a5';

    public function label(): string
    {
        return match ($this) {
            self::THERMAL_80 => 'Thermal 80mm',
            self::THERMAL_58 => 'Thermal 58mm',
            self::A4_A5 => 'A4 / A5',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::THERMAL_80 => 'Printer struk lebar, paling umum di kasir toko.',
            self::THERMAL_58 => 'Printer struk kecil, termasuk printer bluetooth portabel.',
            self::A4_A5 => 'Printer biasa (inkjet/laser) dengan kertas lembaran.',
        };
    }
}
