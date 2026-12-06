<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Product types LoopCasts sells. */
enum ProductType: string implements HasLabel
{
    case Monthly = 'monthly';
    case Yearly = 'yearly';
    case Team = 'team';
    case Single = 'single';
    case Workshop = 'workshop';

    public function getLabel(): string
    {
        return match ($this) {
            self::Monthly => 'Monthly subscription',
            self::Yearly => 'Yearly subscription',
            self::Team => 'Team licence (5 seats)',
            self::Single => 'Single course',
            self::Workshop => 'Company workshop (on quote)',
        };
    }
}
