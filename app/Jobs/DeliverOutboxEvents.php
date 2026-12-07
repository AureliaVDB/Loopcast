<?php

namespace App\Jobs;

use App\Services\Automation\Outbox;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Sends the due outbox events to n8n. Dispatched after the response when an order is paid, so
 * the customer never waits for n8n; `automation:deliver` (scheduled) catches anything missed.
 *
 * A class rather than a closure on purpose: a closure written in a service provider captures the
 * provider (and through it the whole application) and serializes it with the job.
 */
final class DeliverOutboxEvents
{
    use Dispatchable;

    public function handle(Outbox $outbox): void
    {
        $outbox->deliverDue();
    }
}
