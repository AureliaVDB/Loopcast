<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Country names as people typed them ("belgie", "Holland", "USA") to ISO 3166-1 alpha-2, plus the EU list for VAT. */
final class Countries
{
    /** EU member states (VAT area). Greece uses EL in VAT numbers but GR as ISO code. */
    public const EU = ['AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK'];

    /** Names and spellings seen in the order sheets (lower-case, ASCII, without "the "). */
    private const NAMES = [
        'b' => 'BE', 'belgium' => 'BE', 'belgie' => 'BE', 'belgique' => 'BE',
        'nederland' => 'NL', 'netherlands' => 'NL', 'holland' => 'NL',
        'france' => 'FR', 'frankrijk' => 'FR',
        'germany' => 'DE', 'deutschland' => 'DE', 'duitsland' => 'DE',
        'spain' => 'ES', 'espana' => 'ES', 'spanje' => 'ES',
        'italy' => 'IT', 'italie' => 'IT', 'italia' => 'IT',
        'poland' => 'PL', 'polen' => 'PL',
        'luxembourg' => 'LU', 'luxemburg' => 'LU',
        'ireland' => 'IE', 'ierland' => 'IE',
        'switzerland' => 'CH', 'zwitserland' => 'CH',
        'usa' => 'US', 'united states' => 'US', 'verenigde staten' => 'US',
        'uk' => 'GB', 'united kingdom' => 'GB', 'great britain' => 'GB', 'england' => 'GB',
    ];

    /** ISO code, or null when the value is empty or unknown. */
    public static function normalise(?string $value): ?string
    {
        $key = Str::of((string) $value)->ascii()->lower()->trim()->replaceMatches('/^the\s+/', '')->replaceMatches('/\s+/', ' ')->value();

        if ($key === '') {
            return null;
        }

        if (isset(self::NAMES[$key])) {
            return self::NAMES[$key];
        }

        return strlen($key) === 2 && ctype_alpha($key) ? strtoupper($key) : null;
    }

    public static function isEu(?string $code): bool
    {
        return $code !== null && in_array($code, self::EU, true);
    }
}
