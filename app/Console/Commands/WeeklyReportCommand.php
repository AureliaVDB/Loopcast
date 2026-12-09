<?php

namespace App\Console\Commands;

use App\Services\Reports\WeeklyReport;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/** Shows the weekly KPI report that n8n workflow 9 mails on Friday morning. Sends nothing. */
class WeeklyReportCommand extends Command
{
    protected $signature = 'report:weekly {--date= : the report day (default today); the week is the 7 days before it. Figures marked "now" stay today\'s}';

    protected $description = 'Show the weekly KPI report (workflow 9 mails it)';

    public function handle(WeeklyReport $report): int
    {
        $date = $this->option('date');
        $mail = $report->mail($report->build($date ? CarbonImmutable::parse((string) $date)->startOfDay() : null));

        $this->line($mail['subject']);
        $this->newLine();
        $this->line($mail['text']);

        return self::SUCCESS;
    }
}
