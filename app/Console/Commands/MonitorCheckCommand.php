<?php

namespace App\Console\Commands;

use App\Services\Monitoring\HealthCheck;
use Illuminate\Console\Command;

/** The same checks as GET /api/health, in the terminal. Exit code 1 when a part is down. */
class MonitorCheckCommand extends Command
{
    protected $signature = 'monitor:check';

    protected $description = 'Check the database, storage, scheduler, backups and the events to n8n';

    public function handle(HealthCheck $health): int
    {
        $result = $health->run();

        $this->table(['Check', 'Status', 'Detail'], collect($result['checks'])
            ->map(fn (array $check, string $name) => [$name, $check['status'], $check['detail']])->values()->all());
        $this->line("Overall: {$result['status']}");

        return $result['status'] === 'down' ? self::FAILURE : self::SUCCESS;
    }
}
