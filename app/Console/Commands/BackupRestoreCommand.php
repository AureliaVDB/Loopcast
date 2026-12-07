<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupRestorer;
use App\Services\Backup\Backups;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Disaster recovery: put a backup back (database and files). See docs/operations.md. */
class BackupRestoreCommand extends Command
{
    protected $signature = 'backup:restore {name? : a backup file name; default the newest} {--force : do not ask}';

    protected $description = 'Restore the database and the files from a backup (everything since the backup is lost)';

    public function handle(BackupRestorer $restorer): int
    {
        $name = $this->argument('name') ?? Backups::all()->first();
        if ($name === null) {
            $this->error('There is no backup to restore.');

            return self::FAILURE;
        }

        try {
            $summary = $restorer->summary($name);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->line("Backup {$name}: made {$summary['created_at']}, {$summary['rows']} rows in {$summary['tables']} tables, {$summary['files']} files.");
        if (! $this->option('force') && ! $this->confirm('Replace the current database and files with this backup? Everything since the backup is lost.')) {
            return self::FAILURE;
        }

        Artisan::call('down');

        try {
            $result = $restorer->restore($name);
        } catch (Throwable $e) {
            Log::error('Restore failed', ['name' => $name, 'error' => $e->getMessage()]);
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            Artisan::call('up');
        }

        Log::warning('Backup restored', ['name' => $name, 'by' => get_current_user()]);
        $this->info("Restored {$name}: database and {$result['files']} files. Run `php artisan migrate` if the code is newer than the backup.");

        return self::SUCCESS;
    }
}
