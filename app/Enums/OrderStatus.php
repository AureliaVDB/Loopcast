<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Lifecycle of an order. */
enum OrderStatus: string implements HasLabel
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
}
