<?php

namespace App\Filament\Resources\HelpQuestions\Pages;

use App\Filament\Resources\HelpQuestions\HelpQuestionResource;
use Filament\Resources\Pages\ListRecords;

class ListHelpQuestions extends ListRecords
{
    protected static string $resource = HelpQuestionResource::class;
}
