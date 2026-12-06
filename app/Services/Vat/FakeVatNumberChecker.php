<?php

namespace App\Services\Vat;

/**
 * Offline stand-in for VIES (default, tests, CI). Deterministic, so a demo can show all three outcomes:
 * - a number ending in 000 is invalid
 * - a number ending in 999 behaves as "VIES unavailable"
 * - every other well-formed number is valid
 */
final class FakeVatNumberChecker implements VatNumberChecker
{
    public function check(string $vatNumber): VatCheckResult
    {
        return match (true) {
            ! VatNumber::hasValidFormat($vatNumber), str_ends_with($vatNumber, '000') => VatCheckResult::Invalid,
            str_ends_with($vatNumber, '999') => VatCheckResult::Unavailable,
            default => VatCheckResult::Valid,
        };
    }
}
