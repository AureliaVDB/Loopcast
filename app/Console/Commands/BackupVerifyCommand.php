<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupVerifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Weekly: restore the latest backup into a scratch database and compare it with its manifest. */
class BackupVerifyCommand extends Command
{
    protected $signature = 'backup:verify {name? : a backup file name; default the newest}';

    protected $description = 'Prove the latest backup can be restored (scratch database, row counts compared)';

    public function handle(BackupVerifier $verifier): int
    {
        try {
            $result = $verifier->verify($this->argument('name'));
        } catch (Throwable $e) {
            Log::error('Backup check failed', ['error' => $e->getMessage()]);
            $this->error('Backup check failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $rows = collect($result['tables'])
            ->map(fn (array $t, string $table) => [$table, $t['expected'], $t['restored'], $t['expected'] === $t['restored'] ? 'ok' : 'DIFFERENT'])
            ->values()->all();
        $rows[] = ['(files)', $result['files']['expected'], $result['files']['found'], $result['files']['expected'] === $result['files']['found'] ? 'ok' : 'DIFFERENT'];
        $this->table(['Table', 'In backup', 'Restored', ''], $rows);

        if (! $result['ok']) {
            Log::error('Backup check found differences', ['name' => $result['name']]);
            $this->error("{$result['name']} does NOT restore completely.");

            return self::FAILURE;
        }

        Log::info('Backup check passed', ['name' => $result['name']]);
        $this->info("{$result['name']} restores completely.");

        return self::SUCCESS;
    }
}
