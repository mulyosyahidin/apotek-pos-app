<?php

namespace App\Support;

/**
 * Hides most of a customer's name on the public online receipt, which anyone
 * with the link can open: "Budi Santoso" becomes "Bu** Sa*****".
 */
final class MaskName
{
    public static function mask(?string $name): string
    {
        $words = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($words === []) {
            return '-';
        }

        return implode(' ', array_map(function (string $word) {
            $length = mb_strlen($word);
            // Short words keep one letter, so a two-letter name is not shown whole.
            $keep = $length <= 2 ? 1 : 2;

            return mb_substr($word, 0, $keep).str_repeat('*', max($length - $keep, 1));
        }, $words));
    }
}
