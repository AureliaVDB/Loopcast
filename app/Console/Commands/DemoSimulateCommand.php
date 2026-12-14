<?php

namespace App\Console\Commands;

use App\Services\Simulation\CustomerSimulator;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Simulated customers for a demo: orders, support mail, bank payments, seat changes, newsletter sign-ups and
 * questions, at random, through the normal code. Runs in the terminal with a line per event, then stops.
 * Local only, never with the AI on. See docs/operations.md, "Simulated customers".
 */
class DemoSimulateCommand extends Command
{
    protected $signature = 'demo:simulate
        {--minutes=20 : how long to run}
        {--every=45 : about this many seconds between events (it varies a little)}
        {--events= : stop after this many events instead (with --every=0 for a quick burst)}
        {--only= : only this kind of event: order, support, ask, newsletter, bank or seat}';

    protected $description = 'Simulate customers for a demo: random orders, support mail, payments and more (local only)';

    public function handle(CustomerSimulator $simulator): int
    {
        try {
            CustomerSimulator::assertSafe();
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $only = $this->option('only') ? (string) $this->option('only') : null;
        if ($only !== null && ! in_array($only, CustomerSimulator::events(), true)) {
            $this->error('--only must be one of: '.implode(', ', CustomerSimulator::events()).'.');

            return self::FAILURE;
        }

        $every = max(0, (int) $this->option('every'));
        $limit = $this->option('events') !== null ? max(1, (int) $this->option('events')) : null;
        $until = now()->addMinutes(max(1, (int) $this->option('minutes')));

        $this->info($limit !== null
            ? "Simulating {$limit} customer events."
            : "Simulating customers until {$until->format('H:i')}, an event about every {$every} s. Ctrl+C stops.");
        $this->line('Watch: /admin (tickets, payments, orders), Mailpit, and Settings > Automation overview.');
        $this->newLine();

        $counts = [];
        $done = 0;
        while ($limit !== null ? $done < $limit : now()->lessThan($until)) {
            try {
                [$event, $line] = $simulator->tick($only);
                $counts[$event] = ($counts[$event] ?? 0) + 1;
                $this->line(now()->format('H:i:s').'  '.str_pad($event, 12).$line);
            } catch (Throwable $e) {
                $counts['failed'] = ($counts['failed'] ?? 0) + 1;
                $this->warn(now()->format('H:i:s').'  failed      '.$e->getMessage());
            }
            $done++;

            if ($every > 0 && ($limit === null ? now()->lessThan($until) : $done < $limit)) {
                Sleep::for((int) round($every * mt_rand(60, 140) / 100))->seconds();
            }
        }

        $this->newLine();
        $this->info("Done: {$done} events (".collect($counts)->map(fn (int $n, string $e) => "{$e} {$n}")->join(', ').').');

        return self::SUCCESS;
    }
}
