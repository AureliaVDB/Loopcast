<?php

namespace App\Console\Commands;

use App\Services\Billing\BillingRun;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * The daily billing round by hand. Normally n8n workflow 2 starts it every morning through
 * the API; use this when n8n is down, or with --date to see what a given day would do
 * (a demo: --date=2027-01-01 makes the monthly invoices). Safe to run again.
 */
class BillingRunCommand extends Command
{
    protected $signature = 'billing:run {--date= : act as if today is this date (YYYY-MM-DD), for demos and catching up}';

    protected $description = 'Make renewal and monthly invoices, decide reminders, expire ended plans (normally started by n8n)';

    public function handle(BillingRun $billing): int
    {
        $date = $this->option('date') ? CarbonImmutable::parse((string) $this->option('date'))->startOfDay() : CarbonImmutable::today();
        $done = $billing->run($date);

        $this->info("Billing round for {$date->toDateString()}");
        $this->table(['Step', 'Count'], collect($done)->map(fn (int $n, string $step) => [str_replace('_', ' ', $step), $n])->values()->all());
        $this->line('Pending mails are sent by n8n workflow 2 (or see /admin > Finance > Billing mails).');

        return self::SUCCESS;
    }
}
