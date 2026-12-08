<?php

namespace App\Console\Commands;

use App\Services\Reports\AccountantExport;
use App\Support\Quarter;
use Illuminate\Console\Command;
use InvalidArgumentException;

/** Makes the accountant's ZIP for a quarter. Runs by itself on the first day of each quarter; safe to run again. */
class AccountantExportCommand extends Command
{
    protected $signature = 'accountant:export {quarter? : e.g. 2026-Q4; default the last finished quarter}';

    protected $description = 'Make the quarterly ZIP for the accountant (invoices.csv, payments.csv, summary.txt, PDFs)';

    public function handle(AccountantExport $export): int
    {
        try {
            $quarter = $this->argument('quarter') !== null ? Quarter::parse((string) $this->argument('quarter')) : Quarter::previous();
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::INVALID;
        }

        $result = $export->build($quarter);

        $this->info("{$quarter->label()}: {$result['invoices']} invoices, {$result['payments']} payments, {$result['pdfs']} PDFs.");
        $this->line("Saved as storage/app/private/{$result['path']}; finance downloads it from Finance > Revenue.");

        if ($result['pdfs_failed'] > 0) {
            $this->error("{$result['pdfs_failed']} PDFs could not be made; run invoices:render-pdfs and make the export again.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
