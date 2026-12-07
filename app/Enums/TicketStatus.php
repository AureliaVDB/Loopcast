<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum TicketStatus: string implements HasColor, HasLabel
{
    case New = 'new';            // nobody answered yet
    case Open = 'open';          // the customer wrote again
    case Waiting = 'waiting';    // answered, waiting for the customer
    case Closed = 'closed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Waiting => 'Waiting for customer',
            default => ucfirst($this->value),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::New => 'warning',
            self::Open => 'info',
            self::Waiting => 'gray',
            self::Closed => 'success',
        };
    }

    /** @return list<self> */
    public static function needsAnswer(): array
    {
        return [self::New, self::Open];
    }
}
