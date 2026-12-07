<?php

namespace App\Filament\Resources\DataRequests\Pages;

use App\Filament\Resources\DataRequests\DataRequestResource;
use Filament\Resources\Pages\ListRecords;

/** Requests come from customers ("My account"), never typed in. */
class ListDataRequests extends ListRecords
{
    protected static string $resource = DataRequestResource::class;
}
