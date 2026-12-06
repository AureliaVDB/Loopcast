<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** How often a product is billed. */
enum BillingPeriod: string implements HasLabel
{
    case Month = 'month';
    case Year = 'year';
    case Once = 'once';

    public function getLabel(): string
    {
        return match ($this) {
            self::Month => 'Monthly',
            self::Year => 'Yearly',
            self::Once => 'One-off',
        };
    }
}
