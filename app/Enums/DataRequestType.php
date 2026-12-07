<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** GDPR requests a customer can make (articles 15 and 17). */
enum DataRequestType: string implements HasLabel
{
    case Export = 'export';      // right of access: answered at once with "Download my data"
    case Erasure = 'erasure';    // right to erasure: handled by staff (invoices must be kept 7 years)

    public function getLabel(): string
    {
        return match ($this) {
            self::Export => 'Data export',
            self::Erasure => 'Delete my account',
        };
    }
}
