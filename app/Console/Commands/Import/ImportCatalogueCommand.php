<?php

namespace App\Console\Commands\Import;

use App\Imports\CatalogueImporter;
use App\Imports\Support\ImportReport;
use Carbon\CarbonImmutable;

class ImportCatalogueCommand extends LegacyImportCommand
{
    protected $signature = 'import:catalogue'.self::OPTIONS;

    protected $description = 'Import courses and videos from course catalogue.xlsx and the Vimeo export';

    protected function import(string $dir, CarbonImmutable $snapshot): array
    {
        $report = new ImportReport('catalogue');
        (new CatalogueImporter($report, $snapshot))->run($dir);

        return [$report];
    }
}
