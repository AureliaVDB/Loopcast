<?php

namespace App\Services\Vat;

use App\Enums\VatScheme;
use App\Models\Customer;
use App\Support\Countries;

/**
 * The VAT rules from the handbook:
 * - Belgium: 21%, also for Belgian companies
 * - EU private person: 21%
 * - EU company with a VAT number that VIES confirmed: 0%, "VAT reverse charged"
 * - outside the EU: 0%
 *
 * When in doubt the customer pays 21%: an unknown country, a VAT number that was never
 * confirmed, VIES being down, or a VAT number from another country than the address.
 * Charging VAT that turns out not to be due is fixed with a credit note; forgetting
 * VAT that was due is a debt to the tax office.
 */
final class VatCalculator
{
    private const STANDARD_RATE = 2100;

    public function decide(Customer $customer): VatDecision
    {
        $country = $customer->country_code;

        if ($country === null) {
            return new VatDecision(VatScheme::Domestic, self::STANDARD_RATE, 'country unknown: Belgian VAT to be safe');
        }

        if ($country === 'BE') {
            return new VatDecision(VatScheme::Domestic, self::STANDARD_RATE, 'Belgium');
        }

        if (! Countries::isEu($country)) {
            return new VatDecision(VatScheme::Export, 0, 'outside the EU');
        }

        $vatNumber = $customer->vat_number;

        if ($vatNumber !== null && $customer->vat_valid === true && VatNumber::matchesCountry($vatNumber, $country)) {
            return new VatDecision(VatScheme::ReverseCharge, 0, 'EU company, VAT number confirmed by VIES');
        }

        return new VatDecision(VatScheme::EuPrivate, self::STANDARD_RATE, match (true) {
            $vatNumber === null => 'EU private person',
            $customer->vat_valid === false => 'EU, VAT number rejected by VIES',
            ! VatNumber::matchesCountry($vatNumber, $country) => 'EU, VAT number from another country than the address',
            default => 'EU, VAT number not confirmed yet',
        });
    }
}
