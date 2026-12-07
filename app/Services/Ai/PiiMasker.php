<?php

namespace App\Services\Ai;

/**
 * Data minimisation before text goes to an AI provider: e-mail addresses, IBANs, phone
 * numbers, VAT numbers and URLs are replaced by placeholders. The question stays readable
 * ("my colleague [email] needs a seat"); who asked it does not leave the platform.
 */
final class PiiMasker
{
    private const PATTERNS = [
        '[email]' => '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i',
        '[link]' => '#\bhttps?://\S+#i',
        '[iban]' => '/\b[A-Z]{2}\d{2}(?: ?[A-Z0-9]{4}){2,7}(?: ?[A-Z0-9]{1,3})?\b/',
        '[vat-number]' => '/\b(?:BE|NL|FR|DE|LU)\s?0?\d{3}[ .]?\d{3}[ .]?\d{3,4}(?:B\d{2})?\b/i',
        '[phone]' => '/(?<!\w)(?:\+|00)?\d(?:[ \/.\-]?\d){8,}(?!\w)/',   // 9+ digits: invoice 2026-0093 stays
    ];

    public function mask(string $text): string
    {
        foreach (self::PATTERNS as $placeholder => $pattern) {
            $text = (string) preg_replace($pattern, $placeholder, $text);
        }

        return $text;
    }
}
