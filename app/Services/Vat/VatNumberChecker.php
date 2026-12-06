<?php

namespace App\Services\Vat;

/** Asks whether a VAT number exists. Drivers: fake (offline) and vies (EU service); see config/loopcast.php. */
interface VatNumberChecker
{
    /** @param  string  $vatNumber  normalised, with prefix, e.g. "NL123456789B01" */
    public function check(string $vatNumber): VatCheckResult;
}
