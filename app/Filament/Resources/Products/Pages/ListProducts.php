<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use Filament\Resources\Pages\ListRecords;

/** The products are fixed (seeded by code); they can be edited, not added. */
class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;
}
