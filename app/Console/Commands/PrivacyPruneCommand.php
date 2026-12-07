<?php

namespace App\Console\Commands;

use App\Services\Privacy\RetentionPruner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/** Nightly: delete or anonymise personal data past its retention period (see docs/security.md). */
class PrivacyPruneCommand extends Command
{
    protected $signature = 'privacy:prune {--dry-run : only count, change nothing}';

    protected $description = 'Delete or anonymise data past its retention period (GDPR storage limitation)';

    public function handle(RetentionPruner $pruner): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $result = $pruner->run($dryRun);

        $this->table(['What', $dryRun ? 'Would be' : 'Done'], collect($result)->map(fn (int $n, string $what) => [str_replace('_', ' ', $what), $n])->values()->all());
        if (! $dryRun) {
            Log::info('Retention prune', $result);
        }

        return self::SUCCESS;
    }
}
