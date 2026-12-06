<?php

namespace App\Services\Invoicing;

use InvalidArgumentException;

/**
 * Belgian structured payment reference ("gestructureerde mededeling"): +++123/4567/89012+++.
 * 10 digits plus a 2-digit check (the 10 digits modulo 97; 0 becomes 97).
 * Banks check it when the customer types it, so a typo is caught before the money leaves.
 */
final class StructuredReference
{
    public static function fromNumber(int $base): string
    {
        if ($base < 1 || $base > 9_999_999_999) {
            throw new InvalidArgumentException('The base of a structured reference has 1 to 10 digits.');
        }

        $digits = sprintf('%010d', $base).sprintf('%02d', ($base % 97) ?: 97);

        return sprintf('+++%s/%s/%s+++', substr($digits, 0, 3), substr($digits, 3, 4), substr($digits, 7, 5));
    }

    public static function isValid(string $reference): bool
    {
        if (preg_match('#^\+\+\+(\d{3})/(\d{4})/(\d{5})\+\+\+$#', $reference, $m) !== 1) {
            return false;
        }

        $digits = $m[1].$m[2].$m[3];
        $base = (int) substr($digits, 0, 10);

        return $base > 0 && (int) substr($digits, 10, 2) === (($base % 97) ?: 97);
    }
}
