<?php

namespace App\Services\Vat;

/**
 * EU VAT numbers: clean-up and a format check before anything is sent to VIES.
 *
 * The format check only catches typos (wrong length, letters where digits belong).
 * Whether the number really exists is for VIES to say.
 */
final class VatNumber
{
    /** Rough format per member state, without the country prefix. Greece uses EL, not GR. */
    private const FORMATS = [
        'AT' => 'U\d{8}', 'BE' => '[01]\d{9}', 'BG' => '\d{9,10}', 'CY' => '\d{8}[A-Z]', 'CZ' => '\d{8,10}',
        'DE' => '\d{9}', 'DK' => '\d{8}', 'EE' => '\d{9}', 'EL' => '\d{9}', 'ES' => '[A-Z0-9]\d{7}[A-Z0-9]',
        'FI' => '\d{8}', 'FR' => '[A-Z0-9]{2}\d{9}', 'HR' => '\d{11}', 'HU' => '\d{8}', 'IE' => '\d[A-Z0-9+*]\d{5}[A-Z]{1,2}',
        'IT' => '\d{11}', 'LT' => '\d{9}|\d{12}', 'LU' => '\d{8}', 'LV' => '\d{11}', 'MT' => '\d{8}',
        'NL' => '\d{9}B\d{2}', 'PL' => '\d{10}', 'PT' => '\d{9}', 'RO' => '\d{2,10}', 'SE' => '\d{12}',
        'SI' => '\d{8}', 'SK' => '\d{10}',
    ];

    /** "be 0712.345.678" -> "BE0712345678"; empty -> null. */
    public static function normalise(?string $value): ?string
    {
        $clean = strtoupper((string) preg_replace('/[^A-Za-z0-9+*]/', '', (string) $value));

        return $clean === '' ? null : $clean;
    }

    /** The two-letter prefix as VIES expects it (EL for Greece). */
    public static function prefix(string $vatNumber): string
    {
        return substr($vatNumber, 0, 2);
    }

    /** The part after the prefix. */
    public static function body(string $vatNumber): string
    {
        return substr($vatNumber, 2);
    }

    public static function hasValidFormat(?string $vatNumber): bool
    {
        if ($vatNumber === null) {
            return false;
        }

        $format = self::FORMATS[self::prefix($vatNumber)] ?? null;

        return $format !== null && preg_match('/^(?:'.$format.')$/', self::body($vatNumber)) === 1;
    }

    /** Does the VAT number belong to the customer's country (ISO code)? Greece: EL number, GR country. */
    public static function matchesCountry(string $vatNumber, ?string $countryCode): bool
    {
        $prefix = self::prefix($vatNumber);

        return $countryCode !== null && ($prefix === $countryCode || ($prefix === 'EL' && $countryCode === 'GR'));
    }
}
