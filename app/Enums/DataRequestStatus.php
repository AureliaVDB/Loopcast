<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** State of a GDPR request. The law gives one month to answer. */
enum DataRequestStatus: string implements HasColor, HasLabel
{
    case Open = 'open';
    case Done = 'done';
    case Rejected = 'rejected';

    public function getLabel(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Done => 'Done',
            self::Rejected => 'Rejected',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Open => 'warning',
            self::Done => 'success',
            self::Rejected => 'gray',
        };
    }
}
