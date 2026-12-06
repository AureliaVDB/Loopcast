<?php

namespace App\Console\Commands\Import;

use App\Imports\BankImporter;
use App\Imports\CatalogueImporter;
use App\Imports\CustomerImporter;
use App\Imports\InvoiceImporter;
use App\Imports\Support\ImportReport;
use App\Services\Payments\PaymentMatcher;
use Carbon\CarbonImmutable;

class ImportAllCommand extends LegacyImportCommand
{
    protected $signature = 'import:all'.self::OPTIONS;

    protected $description = 'Run every legacy import in order (catalogue, customers, invoices, bank) in one transaction';

    protected function import(string $dir, CarbonImmutable $snapshot): array
    {
        $reports = [
            $catalogue = new ImportReport('catalogue'),
            $customers = new ImportReport('customers'),
            $invoices = new ImportReport('invoices'),
            $bank = new ImportReport('bank'),
        ];

        (new CatalogueImporter($catalogue, $snapshot))->run($dir);
        (new CustomerImporter($customers, $snapshot))->run($dir);
        (new InvoiceImporter($invoices, $snapshot))->run($dir);
        (new BankImporter($bank, $snapshot, app(PaymentMatcher::class)))->run($dir);

        return $reports;
    }
}
