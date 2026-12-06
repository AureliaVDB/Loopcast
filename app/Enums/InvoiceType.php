<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** An invoice or a credit note (which cancels an invoice). */
enum InvoiceType: string implements HasLabel
{
    case Invoice = 'invoice';
    case CreditNote = 'credit_note';

    public function getLabel(): string
    {
        return match ($this) {
            self::Invoice => 'Invoice',
            self::CreditNote => 'Credit note',
        };
    }
}
