<?php

namespace App\Console\Commands;

use App\Services\Automation\Outbox;
use Illuminate\Console\Command;

/** Every minute: send the events that are due (new ones the first try missed, and retries). */
class AutomationDeliverCommand extends Command
{
    protected $signature = 'automation:deliver';

    protected $description = 'Send pending domain events to n8n (retries with back-off)';

    public function handle(Outbox $outbox): int
    {
        [$delivered, $failing] = $outbox->deliverDue();
        if ($delivered + $failing > 0) {
            $this->line("{$delivered} delivered, {$failing} still failing.");
        }

        return self::SUCCESS;
    }
}
