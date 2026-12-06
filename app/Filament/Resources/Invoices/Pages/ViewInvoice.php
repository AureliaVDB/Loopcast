<?php

namespace App\Filament\Resources\Invoices\Pages;

use App\Filament\Actions\MoneyActions;
use App\Filament\Resources\Invoices\InvoiceResource;
use Filament\Resources\Pages\ViewRecord;

class ViewInvoice extends ViewRecord
{
    protected static string $resource = InvoiceResource::class;

    protected function getHeaderActions(): array
    {
        return [MoneyActions::downloadPdf(), MoneyActions::creditNote()];
    }
}
