<?php

namespace App\Filament\Resources\Courses\Pages;

use App\Filament\Resources\Courses\CourseResource;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

/** No delete button: records are never deleted from the panel (see App\Policies\StaffPolicy). */
class EditCourse extends EditRecord
{
    protected static string $resource = CourseResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make()];
    }
}
