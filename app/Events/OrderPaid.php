<?php

namespace App\Events;

use App\Models\Invoice;
use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * An order was paid and fulfilled (access granted, invoice issued).
 * The n8n onboarding workflow (workflow 1) listens to this through a webhook.
 */
final class OrderPaid
{
    use Dispatchable;

    public function __construct(public readonly Order $order, public readonly ?Invoice $invoice) {}
}
