<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Payment state of an invoice; replaces the cell colours (green/orange/none). */
enum InvoiceStatus: string implements HasLabel
{
    case Open = 'open';
    case Paid = 'paid';
    case PartiallyPaid = 'partially_paid';
    case Credited = 'credited';

    public function getLabel(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Paid => 'Paid',
            self::PartiallyPaid => 'Paid, wrong amount',
            self::Credited => 'Credited',
        };
    }
}
