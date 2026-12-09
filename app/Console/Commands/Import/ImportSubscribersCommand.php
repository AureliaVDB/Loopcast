<?php

namespace App\Console\Commands\Import;

use App\Imports\SubscriberImporter;
use App\Imports\Support\ImportReport;
use Carbon\CarbonImmutable;

class ImportSubscribersCommand extends LegacyImportCommand
{
    protected $signature = 'import:subscribers'.self::OPTIONS;

    protected $description = 'Import the old newsletter list minus the "unsubscribe" replies: customers stay, others must confirm. Run after import:customers. Sends no mail.';

    protected function import(string $dir, CarbonImmutable $snapshot): array
    {
        $report = new ImportReport('subscribers');
        (new SubscriberImporter($report, $snapshot))->run($dir);

        return [$report];
    }
}
