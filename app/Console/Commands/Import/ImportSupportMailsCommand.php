<?php

namespace App\Console\Commands\Import;

use App\Imports\Support\ImportReport;
use App\Imports\SupportMailImporter;
use App\Services\Support\RiskScanner;
use App\Services\Support\RuleClassifier;
use Carbon\CarbonImmutable;

class ImportSupportMailsCommand extends LegacyImportCommand
{
    protected $signature = 'import:support-mails'.self::OPTIONS.'
        {--file= : A support inbox JSON export (default: the export in the legacy folder)}';

    protected $description = 'Import the old support mailbox as closed tickets (history and before/after figures). Sends no mail.';

    protected function import(string $dir, CarbonImmutable $snapshot): array
    {
        $report = new ImportReport('support-mails');
        (new SupportMailImporter($report, app(RiskScanner::class), app(RuleClassifier::class)))->run($dir, $this->option('file') ?: null);

        return [$report];
    }
}
