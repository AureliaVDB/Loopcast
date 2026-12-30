<?php

namespace App\Filament\Resources\AssistantActions\Pages;

use App\Filament\Resources\AssistantActions\AssistantActionResource;
use Filament\Resources\Pages\ViewRecord;

/** The page the assistant links to: read what it asks, then approve or reject. */
class ViewAssistantAction extends ViewRecord
{
    protected static string $resource = AssistantActionResource::class;

    protected function getHeaderActions(): array
    {
        return [AssistantActionResource::approveAction(), AssistantActionResource::rejectAction()];
    }
}
