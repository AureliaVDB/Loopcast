<?php

namespace App\Filament\Resources\BillingNotices\Pages;

use App\Filament\Resources\BillingNotices\BillingNoticeResource;
use Filament\Resources\Pages\ListRecords;

class ListBillingNotices extends ListRecords
{
    protected static string $resource = BillingNoticeResource::class;
}
