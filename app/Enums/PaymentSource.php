<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Where a payment record came from. */
enum PaymentSource: string implements HasLabel
{
    case KbcCsv = 'kbc_csv';
    case Stripe = 'stripe';
    case Fake = 'fake';
    case Manual = 'manual';

    public function getLabel(): string
    {
        return match ($this) {
            self::KbcCsv => 'KBC bank export',
            self::Stripe => 'Stripe',
            self::Fake => 'Fake driver (demo)',
            self::Manual => 'Entered by staff',
        };
    }
}
