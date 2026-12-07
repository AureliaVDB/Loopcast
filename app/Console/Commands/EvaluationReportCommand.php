<?php

namespace App\Console\Commands;

use App\Services\Reports\EvaluationReport;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/** The measured figures for docs/evaluation.md. Read-only; counts and durations only. */
class EvaluationReportCommand extends Command
{
    protected $signature = 'report:evaluation {--since= : only count what happened from this date on (YYYY-MM-DD)}';

    protected $description = 'Print the figures for the evaluation: matching, waiting times, renewals, support, automation';

    public function handle(): int
    {
        $since = $this->option('since');
        if ($since !== null && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $since)) {
            $this->error('Give --since as YYYY-MM-DD.');

            return self::INVALID;
        }

        $report = new EvaluationReport($since ? Carbon::parse((string) $since)->startOfDay() : null);
        $this->info($since ? "From {$since} on" : 'Everything in the database');

        foreach ($report->sections() as $section => $figures) {
            $this->newLine();
            $this->line("<options=bold>{$section}</>");
            $this->table(['Figure', 'Value'], collect($figures)->map(fn ($value, string $figure) => [$figure, $value])->values()->all());
        }

        return self::SUCCESS;
    }
}
