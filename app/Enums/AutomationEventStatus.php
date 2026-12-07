<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum AutomationEventStatus: string implements HasColor, HasLabel
{
    case Pending = 'pending';       // not sent yet, or waiting for the next try
    case Delivered = 'delivered';   // n8n accepted it
    case Failed = 'failed';         // gave up after every retry: needs a person

    public function getLabel(): string
    {
        return ucfirst($this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Delivered => 'success',
            self::Failed => 'danger',
        };
    }
}
