<?php

namespace App\Filament\Resources\Subscriptions\Pages;

use App\Filament\Resources\Subscriptions\SubscriptionResource;
use Filament\Resources\Pages\ListRecords;

/** Subscriptions start from a paid order, not by hand. */
class ListSubscriptions extends ListRecords
{
    protected static string $resource = SubscriptionResource::class;
}
