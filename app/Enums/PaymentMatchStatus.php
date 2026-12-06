<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Whether a payment is linked to an invoice, and who decided. */
enum PaymentMatchStatus: string implements HasColor, HasLabel
{
    case Unmatched = 'unmatched';
    case Suggested = 'suggested';
    case Matched = 'matched';
    case Confirmed = 'confirmed';
    case Ignored = 'ignored';

    public function getLabel(): string
    {
        return match ($this) {
            self::Unmatched => 'Unmatched',
            self::Suggested => 'Suggested, needs confirmation',
            self::Matched => 'Matched automatically',
            self::Confirmed => 'Confirmed by staff',
            self::Ignored => 'Not a customer payment',
        };
    }

    /** Badge colour in the staff panel. */
    public function getColor(): string
    {
        return match ($this) {
            self::Unmatched => 'danger',
            self::Suggested => 'warning',
            self::Matched => 'success',
            self::Confirmed => 'success',
            self::Ignored => 'gray',
        };
    }
}
