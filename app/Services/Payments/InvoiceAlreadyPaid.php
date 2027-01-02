<?php

namespace App\Services\Payments;

use App\Models\Invoice;
use RuntimeException;

/** A payment was confirmed for an invoice that is already paid: most likely the customer paid twice. */
final class InvoiceAlreadyPaid extends RuntimeException
{
    public function __construct(public readonly Invoice $invoice)
    {
        parent::__construct("Invoice {$invoice->number} is already paid.");
    }
}
