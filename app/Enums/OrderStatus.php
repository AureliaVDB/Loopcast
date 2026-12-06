<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Lifecycle of an order. */
enum OrderStatus: string implements HasColor, HasLabel
{
    case Pending = 'pending';
    case AwaitingPayment = 'awaiting_payment';
    case Paid = 'paid';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Pending (data incomplete)',
            self::AwaitingPayment => 'Awaiting payment',
            self::Paid => 'Paid',
            self::Cancelled => 'Cancelled',
        };
    }

    /** Badge colour in the staff panel. */
    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'gray',
            self::AwaitingPayment => 'warning',
            self::Paid => 'success',
            self::Cancelled => 'danger',
        };
    }
}
