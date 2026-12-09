<?php

namespace App\Console\Commands\Import;

use App\Imports\BankImporter;
use App\Imports\CatalogueImporter;
use App\Imports\CustomerImporter;
use App\Imports\InvoiceImporter;
use App\Imports\SubscriberImporter;
use App\Imports\Support\ImportReport;
use App\Imports\SupportMailImporter;
use App\Services\Payments\PaymentMatcher;
use App\Services\Support\RiskScanner;
use App\Services\Support\RuleClassifier;
use Carbon\CarbonImmutable;

class ImportAllCommand extends LegacyImportCommand
{
    protected $signature = 'import:all'.self::OPTIONS;

    protected $description = 'Run every legacy import in order (catalogue, customers, invoices, bank, support mails, newsletter list) in one transaction';

    protected function import(string $dir, CarbonImmutable $snapshot): array
    {
        $reports = [
            $catalogue = new ImportReport('catalogue'),
            $customers = new ImportReport('customers'),
            $invoices = new ImportReport('invoices'),
            $bank = new ImportReport('bank'),
            $support = new ImportReport('support-mails'),
            $subscribers = new ImportReport('subscribers'),
        ];

        (new CatalogueImporter($catalogue, $snapshot))->run($dir);
        (new CustomerImporter($customers, $snapshot))->run($dir);
        (new InvoiceImporter($invoices, $snapshot))->run($dir);
        // A matcher without FulfilOrder: an import (or its dry run) never grants access or sends mails.
        (new BankImporter($bank, $snapshot, new PaymentMatcher(fulfil: null)))->run($dir);
        (new SupportMailImporter($support, app(RiskScanner::class), app(RuleClassifier::class)))->run($dir);
        (new SubscriberImporter($subscribers, $snapshot))->run($dir);   // after the customers: they decide who stays subscribed

        return $reports;
    }
}
