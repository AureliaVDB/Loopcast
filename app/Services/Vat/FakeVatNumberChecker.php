<?php

namespace App\Services\Vat;

/**
 * Offline stand-in for VIES (default, tests, CI). Deterministic, so a demo can show all three outcomes:
 * - a number ending in 000 is invalid
 * - a number ending in 999 behaves as "VIES unavailable"
 * - every other well-formed number is valid
 * Dutch numbers end in B01, B02, ...: that suffix is ignored, so NL123456000B01 is invalid.
 */
final class FakeVatNumberChecker implements VatNumberChecker
{
    public function check(string $vatNumber): VatCheckResult
    {
        $number = (string) preg_replace('/B\d{2}$/', '', $vatNumber);

        return match (true) {
            ! VatNumber::hasValidFormat($vatNumber), str_ends_with($number, '000') => VatCheckResult::Invalid,
            str_ends_with($number, '999') => VatCheckResult::Unavailable,
            default => VatCheckResult::Valid,
        };
    }
}
