<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Which VAT rule applies (see CLAUDE.md VAT rules). */
enum VatScheme: string implements HasLabel
{
    case Domestic = 'domestic';
    case EuPrivate = 'eu_private';
    case ReverseCharge = 'reverse_charge';
    case Export = 'export';

    public function getLabel(): string
    {
        return match ($this) {
            self::Domestic => 'Belgium 21%',
            self::EuPrivate => 'EU private person 21%',
            self::ReverseCharge => 'EU company, VAT reverse charged',
            self::Export => 'Outside the EU 0%',
        };
    }
}
