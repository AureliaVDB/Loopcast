<?php

namespace App\Console\Commands\Import;

use App\Imports\CustomerImporter;
use App\Imports\Support\ImportReport;
use Carbon\CarbonImmutable;

class ImportCustomersCommand extends LegacyImportCommand
{
    protected $signature = 'import:customers'.self::OPTIONS;

    protected $description = 'Import customers, orders, logins, subscriptions and team seats (orders 2025/2026 + old users table). Run import:catalogue first.';

    protected function import(string $dir, CarbonImmutable $snapshot): array
    {
        $report = new ImportReport('customers');
        (new CustomerImporter($report, $snapshot))->run($dir);

        return [$report];
    }
}
