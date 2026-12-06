<?php

namespace App\Filament\Resources\Invoices\Pages;

use App\Filament\Resources\Invoices\InvoiceResource;
use Filament\Resources\Pages\ListRecords;

/** Invoices are issued by the platform, never typed in. */
class ListInvoices extends ListRecords
{
    protected static string $resource = InvoiceResource::class;
}
