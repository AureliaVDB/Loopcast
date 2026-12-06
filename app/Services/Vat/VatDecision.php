<?php

namespace App\Services\Vat;

use App\Enums\VatScheme;

/** Which VAT rule applies to a customer, and the VAT on an amount under that rule. */
final readonly class VatDecision
{
    /** @param  int  $rateBasisPoints  21% = 2100 (integers only: money is never a float here) */
    public function __construct(public VatScheme $scheme, public int $rateBasisPoints, public string $reason) {}

    /** The rate as stored in the database ("21.00"). */
    public function rate(): string
    {
        return sprintf('%d.%02d', intdiv($this->rateBasisPoints, 100), $this->rateBasisPoints % 100);
    }

    /**
     * VAT on an amount excl. VAT, rounded half away from zero to the cent.
     * Works for credit notes too: -14900 gives -3129, the exact mirror of 14900.
     */
    public function vatCents(int $amountExclCents): int
    {
        $vat = intdiv(abs($amountExclCents) * $this->rateBasisPoints + 5000, 10000);

        return $amountExclCents < 0 ? -$vat : $vat;
    }

    public function reverseCharged(): bool
    {
        return $this->scheme === VatScheme::ReverseCharge;
    }
}
