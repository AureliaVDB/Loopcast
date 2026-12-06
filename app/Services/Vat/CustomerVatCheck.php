<?php

namespace App\Services\Vat;

use App\Models\Customer;

/**
 * Keeps customers.vat_valid up to date with VIES.
 *
 * - no VAT number: vat_valid is cleared
 * - checked less than `recheck_after_days` ago: the stored answer is used (VIES is slow and rate-limited)
 * - VIES unavailable: the stored answer stays as it was (a never-checked number stays null, so 21% applies)
 */
final class CustomerVatCheck
{
    public function __construct(private readonly VatNumberChecker $checker, private readonly int $recheckAfterDays) {}

    public function refresh(Customer $customer, bool $force = false): VatCheckResult
    {
        if ($customer->vat_number === null) {
            if ($customer->vat_valid !== null) {
                $customer->update(['vat_valid' => null, 'vat_checked_at' => null]);
            }

            return VatCheckResult::Invalid;
        }

        if (! $force && $customer->vat_valid !== null && $customer->vat_checked_at?->greaterThan(now()->subDays($this->recheckAfterDays))) {
            return $customer->vat_valid ? VatCheckResult::Valid : VatCheckResult::Invalid;
        }

        $result = $this->checker->check($customer->vat_number);

        if ($result !== VatCheckResult::Unavailable) {
            $customer->update(['vat_valid' => $result === VatCheckResult::Valid, 'vat_checked_at' => now()]);
        }

        return $result;
    }
}
