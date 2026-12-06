<?php

namespace App\Services\Vat;

/** The answer of a VAT number check. */
enum VatCheckResult: string
{
    case Valid = 'valid';
    case Invalid = 'invalid';
    /** VIES or the member state's database did not answer. Not the same as invalid. */
    case Unavailable = 'unavailable';
}
