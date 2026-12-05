<?php

namespace App\Services;

use App\Enums\PurchaseOrderNumberReset;
use App\Models\Setting;
use Carbon\CarbonInterface;
use Throwable;

/**
 * Purchase order settings, stored in the settings table: the number format
 * (a template with tokens) and when its running number restarts.
 *
 * Tokens: {N…} the running number padded to as many digits as N's (2 to 6),
 * {YYYY} {YY} {MM} {DD} {YYYYMMDD} the order date, {BULAN_ROMAWI} its month
 * in Roman numerals. E.g. {NNN}/SP/APT-REDHO/{BULAN_ROMAWI}/{YYYY} gives
 * 001/SP/APT-REDHO/XII/2026.
 */
class PurchaseOrderSettings
{
    public const NUMBER_FORMAT_KEY = 'purchase_order.number_format';

    public const NUMBER_RESET_KEY = 'purchase_order.number_reset';

    public const DEFAULT_NUMBER_FORMAT = 'PO-{YYYYMMDD}-{NNN}';

    public const DEFAULT_NUMBER_RESET = PurchaseOrderNumberReset::DAILY;

    /** purchase_orders.number holds 64; a format may not get near it. */
    public const MAX_FORMAT_LENGTH = 48;

    private const ROMAN_MONTHS = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    /**
     * The tokens that take a part of the order date.
     */
    private const DATE_TOKENS = ['YYYYMMDD', 'YYYY', 'YY', 'MM', 'DD', 'BULAN_ROMAWI'];

    /**
     * The number format and its reset period as saved; both fall back to the
     * defaults when either is missing or they do not fit together.
     *
     * @return array{format: string, reset: PurchaseOrderNumberReset}
     */
    public function numbering(): array
    {
        $format = $this->read(self::NUMBER_FORMAT_KEY);
        $reset = PurchaseOrderNumberReset::tryFrom((string) $this->read(self::NUMBER_RESET_KEY));

        if (! is_string($format) || $reset === null || $this->formatErrors($format, $reset) !== []) {
            return ['format' => self::DEFAULT_NUMBER_FORMAT, 'reset' => self::DEFAULT_NUMBER_RESET];
        }

        return ['format' => $format, 'reset' => $reset];
    }

    /**
     * Save both together: a format is only valid with its reset period.
     * Validate with formatErrors() first.
     */
    public function save(string $format, PurchaseOrderNumberReset $reset): void
    {
        Setting::query()->updateOrCreate(['key' => self::NUMBER_FORMAT_KEY], ['value' => $format]);
        Setting::query()->updateOrCreate(['key' => self::NUMBER_RESET_KEY], ['value' => $reset->value]);
    }

    /**
     * What is wrong with a format for a reset period, as messages; empty when
     * it can be used. It needs exactly one running number token, only known
     * tokens, and the date parts that keep numbers of different periods apart
     * (e.g. month and year when it restarts monthly).
     *
     * @return list<string>
     */
    public function formatErrors(string $format, PurchaseOrderNumberReset $reset): array
    {
        $errors = [];

        if (trim($format) === '') {
            return ['Format nomor wajib diisi.'];
        }

        if (mb_strlen($format) > self::MAX_FORMAT_LENGTH) {
            $errors[] = 'Format nomor maksimal '.self::MAX_FORMAT_LENGTH.' karakter.';
        }

        preg_match_all('/\{([^{}]*)\}/', $format, $matches);
        $tokens = $matches[1];
        $sequences = array_filter($tokens, fn (string $token) => preg_match('/^N{2,6}$/', $token) === 1);

        if (count($sequences) !== 1) {
            $errors[] = 'Format nomor harus berisi tepat satu nomor urut, misal {NNN}.';
        }

        $unknown = array_diff($tokens, $sequences, self::DATE_TOKENS);
        if ($unknown !== []) {
            $errors[] = 'Kode tidak dikenal: '.implode(', ', array_map(fn ($token) => '{'.$token.'}', array_unique($unknown))).'.';
        }

        $rest = preg_replace('/\{[^{}]*\}/', '', $format);
        if (preg_match('/[^A-Za-z0-9\-\/._ ]/', (string) $rest)) {
            $errors[] = 'Selain kode, format hanya boleh berisi huruf, angka, spasi, dan tanda - / . _';
        }

        $has = fn (string ...$any) => array_intersect($any, $tokens) !== [];
        $year = $has('YYYY', 'YY', 'YYYYMMDD');
        $month = $has('MM', 'BULAN_ROMAWI', 'YYYYMMDD');
        $day = $has('DD', 'YYYYMMDD');

        $missing = match ($reset) {
            PurchaseOrderNumberReset::DAILY => ! ($year && $month && $day),
            PurchaseOrderNumberReset::MONTHLY => ! ($year && $month),
            PurchaseOrderNumberReset::YEARLY => ! $year,
            PurchaseOrderNumberReset::NEVER => false,
        };

        if ($missing) {
            $errors[] = match ($reset) {
                PurchaseOrderNumberReset::DAILY => 'Nomor urut yang diulang setiap hari butuh tanggal, bulan, dan tahun di format, misal {YYYYMMDD}.',
                PurchaseOrderNumberReset::MONTHLY => 'Nomor urut yang diulang setiap bulan butuh bulan dan tahun di format, misal {BULAN_ROMAWI}/{YYYY}.',
                default => 'Nomor urut yang diulang setiap tahun butuh tahun di format, misal {YYYY}.',
            };
        }

        return $errors;
    }

    /**
     * The number for a running number on a date, in a format.
     */
    public function render(string $format, CarbonInterface $date, int $sequence): string
    {
        return (string) preg_replace_callback('/\{([^{}]*)\}/', function (array $match) use ($date, $sequence) {
            $token = $match[1];

            if (preg_match('/^N{2,6}$/', $token)) {
                return str_pad((string) $sequence, strlen($token), '0', STR_PAD_LEFT);
            }

            return match ($token) {
                'YYYYMMDD' => $date->format('Ymd'),
                'YYYY' => $date->format('Y'),
                'YY' => $date->format('y'),
                'MM' => $date->format('m'),
                'DD' => $date->format('d'),
                'BULAN_ROMAWI' => self::ROMAN_MONTHS[$date->month - 1],
                default => $match[0],
            };
        }, $format);
    }

    private function read(string $key): mixed
    {
        try {
            return Setting::query()->where('key', $key)->value('value');
        } catch (Throwable) {
            return null;
        }
    }
}
