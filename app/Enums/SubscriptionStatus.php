<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** State of a subscription. */
enum SubscriptionStatus: string implements HasLabel
{
    case Active = 'active';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
    case Suspended = 'suspended';

    public function getLabel(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Expired => 'Expired',
            self::Cancelled => 'Cancelled',
            self::Suspended => 'Suspended (unpaid)',
        };
    }
}
