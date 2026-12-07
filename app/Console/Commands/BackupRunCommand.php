<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupMaker;
use App\Services\Backup\Backups;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Throwable;

/** Nightly: database + files into one encrypted zip, then old backups are thinned out. */
class BackupRunCommand extends Command
{
    protected $signature = 'backup:run {--no-prune : keep every older backup}';

    protected $description = 'Back up the database, the video files and the invoice PDFs into one encrypted zip';

    public function handle(BackupMaker $maker): int
    {
        try {
            $backup = $maker->run();
        } catch (Throwable $e) {
            Log::error('Backup failed', ['error' => $e->getMessage()]);
            $this->error('Backup failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("Backup {$backup['name']}: ".Number::fileSize($backup['bytes']).', '
            .array_sum($backup['tables']).' rows in '.count($backup['tables']).' tables, '.$backup['files'].' files.');
        Log::info('Backup made', ['name' => $backup['name'], 'bytes' => $backup['bytes'], 'files' => $backup['files']]);

        if (! $this->option('no-prune')) {
            $old = Backups::toDelete(Backups::all(), now());
            Storage::disk(BackupMaker::DISK)->delete($old);
            $this->line(count($old).' older backup(s) removed (kept: 7 daily, 4 weekly, 12 monthly).');
        }

        return self::SUCCESS;
    }
}
