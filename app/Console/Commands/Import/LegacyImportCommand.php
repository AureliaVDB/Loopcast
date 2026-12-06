<?php

namespace App\Console\Commands\Import;

use App\Imports\Support\ImportReport;
use Carbon\CarbonImmutable;
use Database\Seeders\ProductSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Shared behaviour of the import:* commands:
 *  - reads from the read-only legacy folder (config loopcast.legacy.path, or --path)
 *  - everything in one database transaction: an error leaves the database as it was
 *  - --dry-run runs the whole import and rolls it back, so the report shows what *would* happen
 *  - idempotent: every row has a stable key (legacy_ref, e-mail, Vimeo id, bank line hash)
 *  - no audit-log entry per imported row; one entry per run with the counters instead
 */
abstract class LegacyImportCommand extends Command
{
    protected const OPTIONS = '
        {--path= : Folder with the old Dropbox files (default: config loopcast.legacy.path)}
        {--dry-run : Run the import, show the report, then roll everything back}';

    /** @return list<ImportReport> */
    abstract protected function import(string $dir, CarbonImmutable $snapshot): array;

    public function handle(): int
    {
        $dir = rtrim((string) ($this->option('path') ?: config('loopcast.legacy.path')), '/');

        if (! is_dir($dir)) {
            $this->error("Legacy data folder not found: {$dir}");
            $this->line('Mount it first: see "Importing the old data" in README.md.');

            return self::FAILURE;
        }

        $snapshot = CarbonImmutable::parse((string) config('loopcast.legacy.snapshot_date'));
        $dryRun = (bool) $this->option('dry-run');

        activity()->disableLogging();
        DB::beginTransaction();

        try {
            (new RoleSeeder)->run();
            (new ProductSeeder)->run();
            $reports = $this->import($dir, $snapshot);
        } catch (Throwable $e) {
            DB::rollBack();
            activity()->enableLogging();

            throw $e;
        }

        $dryRun ? DB::rollBack() : DB::commit();
        activity()->enableLogging();

        foreach ($reports as $report) {
            $report->render($this);
            $this->line('Full list of findings: '.$report->save());

            if (! $dryRun) {
                activity('import')
                    ->withProperties(['counters' => $report->counters(), 'findings' => $report->summary(), 'path' => $dir])
                    ->log("import {$report->name}");
            }
        }

        $this->newLine();
        $dryRun ? $this->warn('Dry run: nothing was saved.') : $this->info('Import finished.');

        return self::SUCCESS;
    }
}
