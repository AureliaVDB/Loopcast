<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Publication state of a course. */
enum CourseStatus: string implements HasLabel
{
    case Draft = 'draft';
    case Published = 'published';
    case Archived = 'archived';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Published => 'Published',
            self::Archived => 'Archived',
        };
    }
}
