<?php

namespace App\Enums;

use App\Traits\EnumToArray;

/**
 * The receipt printer at the cashier. Each option has its own receipt
 * template and paper settings, used for both printing and the PDF.
 */
enum ReceiptPaperSize: string
{
    use EnumToArray;

    case THERMAL_80 = 'thermal-80';
    case THERMAL_58 = 'thermal-58';
    case A4_A5 = 'a4-a5';

    private const POINTS_PER_MM = 72 / 25.4;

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

    /**
     * The Blade template of this option's receipt.
     */
    public function view(): string
    {
        return 'receipts.'.$this->value;
    }

    public function isThermal(): bool
    {
        return $this !== self::A4_A5;
    }

    /**
     * Roll width in mm, or null for sheet paper.
     */
    public function paperWidthMm(): ?int
    {
        return match ($this) {
            self::THERMAL_80 => 80,
            self::THERMAL_58 => 58,
            self::A4_A5 => null,
        };
    }

    /**
     * Width the print head can reach (576 dots on 80mm, 384 on 58mm), so
     * nothing is laid out where the printer cannot print.
     */
    public function printableWidthMm(): ?int
    {
        return match ($this) {
            self::THERMAL_80 => 72,
            self::THERMAL_58 => 48,
            self::A4_A5 => null,
        };
    }

    /**
     * Roll width in PDF points (Dompdf's unit), or null for sheet paper.
     */
    public function paperWidthPoints(): ?float
    {
        $width = $this->paperWidthMm();

        return $width !== null ? $width * self::POINTS_PER_MM : null;
    }

    /**
     * Dompdf paper name for sheet paper.
     */
    public function sheetPaper(): string
    {
        return 'A5';
    }
}
