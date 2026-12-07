<?php

namespace App\Console\Commands\Import;

use App\Imports\BankImporter;
use App\Imports\Support\ImportReport;
use App\Services\Payments\PaymentMatcher;
use Carbon\CarbonImmutable;

class ImportBankCommand extends LegacyImportCommand
{
    protected $signature = 'import:bank'.self::OPTIONS.'
        {--file= : A KBC CSV export (default: the export in the legacy folder)}';

    protected $description = 'Import a KBC bank export and match the payments to invoices. Run import:invoices first.';

    protected function import(string $dir, CarbonImmutable $snapshot): array
    {
        $report = new ImportReport('bank');
        // A matcher without FulfilOrder: an import (or its dry run) never grants access or sends mails.
        (new BankImporter($report, $snapshot, new PaymentMatcher(fulfil: null)))->run($dir, $this->option('file') ?: null);

        return [$report];
    }
}
