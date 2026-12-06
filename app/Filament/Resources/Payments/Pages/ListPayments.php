<?php

namespace App\Filament\Resources\Payments\Pages;

use App\Filament\Resources\Payments\PaymentResource;
use Filament\Resources\Pages\ListRecords;

/** Payments come from the bank import or the payment provider. */
class ListPayments extends ListRecords
{
    protected static string $resource = PaymentResource::class;
}
