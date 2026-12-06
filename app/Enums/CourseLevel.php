<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Course difficulty; the catalogue used synonyms (easy, medium, expert) that the import maps onto these. */
enum CourseLevel: string implements HasLabel
{
    case Beginner = 'beginner';
    case Intermediate = 'intermediate';
    case Advanced = 'advanced';

    public function getLabel(): string
    {
        return match ($this) {
            self::Beginner => 'Beginner',
            self::Intermediate => 'Intermediate',
            self::Advanced => 'Advanced',
        };
    }
}
