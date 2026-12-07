<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** The queue a ticket lands in. Anyone with support access can still pick it up ("Assign to me"). */
enum SupportTeam: string implements HasLabel
{
    case Support = 'support';   // Lotte
    case Finance = 'finance';   // invoices, VAT, PO numbers
    case Admin = 'admin';       // refunds and cancellations: Marieke decides

    public function getLabel(): string
    {
        return ucfirst($this->value);
    }
}
