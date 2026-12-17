<?php

namespace App\Filament\Resources\Courses\Pages;

use App\Enums\CourseStatus;
use App\Filament\Resources\Courses\CourseResource;
use App\Models\Course;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewCourse extends ViewRecord
{
    protected static string $resource = CourseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // One click instead of Edit > Status > Save. Same right as editing the course.
            Action::make('publish')->label('Publish')->icon(Heroicon::OutlinedGlobeAlt)->color('success')
                ->authorize(fn (Course $record) => auth()->user()?->can('update', $record) ?? false)
                ->visible(fn (Course $record) => $record->status !== CourseStatus::Published)
                ->requiresConfirmation()
                ->modalDescription('Customers see the course on the site right away.')
                ->action(function (Course $record) {
                    $record->update(['status' => CourseStatus::Published]);
                    Notification::make()->success()->title('Published: the course is on the site')->send();
                }),
            Action::make('unpublish')->label('Back to draft')->icon(Heroicon::OutlinedEyeSlash)->color('gray')
                ->authorize(fn (Course $record) => auth()->user()?->can('update', $record) ?? false)
                ->visible(fn (Course $record) => $record->status === CourseStatus::Published)
                ->requiresConfirmation()
                ->modalDescription('The course disappears from the site, also for customers who bought it, until it is published again.')
                ->action(function (Course $record) {
                    $record->update(['status' => CourseStatus::Draft]);
                    Notification::make()->success()->title('Back to draft: hidden from customers')->send();
                }),
            EditAction::make(),
        ];
    }
}
