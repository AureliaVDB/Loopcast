<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use Filament\Resources\Pages\ListRecords;

/** Orders come from the checkout or the import; there is no "new order" button. */
class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;
}
