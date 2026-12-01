<?php

namespace App\Support;

/**
 * Random code of an online receipt link, e.g. "hsgA78".
 *
 * 56 characters: a-z, A-Z and 2-9 without the look-alikes 0 O o 1 l I, since
 * customers may type the link from a printed receipt. 56^6 ≈ 30.8 billion
 * codes; random_int is a CSPRNG, so codes cannot be predicted from others.
 */
final class PublicReceiptCode
{
    public const LENGTH = 6;

    public const ALPHABET = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * Route constraint matching any code this class can produce.
     */
    public const PATTERN = '[a-km-np-zA-HJ-NP-Z2-9]{6}';

    public static function generate(): string
    {
        $last = strlen(self::ALPHABET) - 1;
        $code = '';

        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, $last)];
        }

        return $code;
    }
}
