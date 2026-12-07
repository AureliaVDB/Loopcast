<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum AutomationRunStatus: string implements HasColor, HasLabel
{
    case Success = 'success';
    case Error = 'error';

    public function getLabel(): string
    {
        return ucfirst($this->value);
    }

    public function getColor(): string
    {
        return $this === self::Success ? 'success' : 'danger';
    }
}
