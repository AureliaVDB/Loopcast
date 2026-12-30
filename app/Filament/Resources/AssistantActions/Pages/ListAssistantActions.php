<?php

namespace App\Filament\Resources\AssistantActions\Pages;

use App\Filament\Resources\AssistantActions\AssistantActionResource;
use Filament\Resources\Pages\ListRecords;

/** Requests only come from the staff AI assistant, never typed in. */
class ListAssistantActions extends ListRecords
{
    protected static string $resource = AssistantActionResource::class;
}
