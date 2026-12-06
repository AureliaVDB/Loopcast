<?php

namespace App\Console\Commands\Import;

use App\Imports\InvoiceImporter;
use App\Imports\Support\ImportReport;
use Carbon\CarbonImmutable;

class ImportInvoicesCommand extends LegacyImportCommand
{
    protected $signature = 'import:invoices'.self::OPTIONS;

    protected $description = 'Import the invoice register (Facturen 2026.xlsx) and report gaps and duplicates. Run import:customers first.';

    protected function import(string $dir, CarbonImmutable $snapshot): array
    {
        $report = new ImportReport('invoices');
        (new InvoiceImporter($report, $snapshot))->run($dir);

        return [$report];
    }
}
