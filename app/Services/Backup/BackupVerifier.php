<?php

namespace App\Services\Backup;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Proves a backup can be restored: opens the encrypted zip, restores the dump into a scratch
 * database (never the real one), and compares the row count of every table and the number of
 * files with the manifest. The scratch database is dropped afterwards.
 */
final class BackupVerifier
{
    /** @return array{name: string, tables: array<string, array{expected: int, restored: int}>, files: array{expected: int, found: int}, ok: bool} */
    public function verify(?string $name = null): array
    {
        $name ??= Backups::all()->first() ?? throw new RuntimeException('There is no backup to check yet.');
        $password = Backups::password();
        $work = Backups::tempDirectory('verify');
        $scratch = (string) config('loopcast.backup.verify_database');

        try {
            $zipPath = $work.'/backup.zip';
            $in = Storage::disk(BackupMaker::DISK)->readStream($name);
            if (! is_resource($in)) {
                throw new RuntimeException("Cannot read backup {$name}.");
            }
            $out = fopen($zipPath, 'w');
            stream_copy_to_stream($in, $out);
            fclose($in);
            fclose($out);

            $zip = new ZipArchive;
            if ($zip->open($zipPath) !== true) {
                throw new RuntimeException("{$name} is not a readable zip.");
            }
            $zip->setPassword($password);
            if (! $zip->extractTo($work, ['manifest.json', 'database.dump'])) {
                throw new RuntimeException("Cannot open {$name}: wrong BACKUP_PASSWORD, or the file is damaged.");
            }

            $manifest = json_decode((string) file_get_contents($work.'/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
            $filesFound = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                if (str_starts_with((string) $zip->getNameIndex($i), 'files/')) {
                    $filesFound++;
                }
            }
            $zip->close();

            $restored = $this->restoreAndCount($work.'/database.dump', $scratch);

            $tables = [];
            foreach ($manifest['database']['tables'] as $table => $expected) {
                $tables[$table] = ['expected' => (int) $expected, 'restored' => $restored[$table] ?? -1];
            }
            $files = ['expected' => (int) $manifest['files'], 'found' => $filesFound];
            $ok = $files['expected'] === $files['found']
                && collect($tables)->every(fn (array $t) => $t['expected'] === $t['restored']);

            return ['name' => $name, 'tables' => $tables, 'files' => $files, 'ok' => $ok];
        } finally {
            $this->dropScratch($scratch);
            File::deleteDirectory($work);
        }
    }

    /** @return array<string, int> */
    private function restoreAndCount(string $dump, string $scratch): array
    {
        if ($scratch === (string) config('database.connections.'.config('database.default').'.database')) {
            throw new RuntimeException('The scratch database must not be the real database.');
        }

        $this->dropScratch($scratch);
        $this->pg(['createdb', ...Backups::pgConnectionArguments(), $scratch]);
        $this->pg(['pg_restore', '--no-owner', '--no-privileges', '--exit-on-error', ...Backups::pgConnectionArguments(), '--dbname='.$scratch, $dump]);

        try {
            return app(BackupMaker::class)->countRows(Backups::separateConnection('backup_verify', $scratch));
        } finally {
            DB::purge('backup_verify');
        }
    }

    private function dropScratch(string $scratch): void
    {
        DB::purge('backup_verify');
        $this->pg(['dropdb', '--if-exists', '--force', ...Backups::pgConnectionArguments(), $scratch]);
    }

    /** @param  list<string>  $command */
    private function pg(array $command): void
    {
        $result = Process::env(Backups::pgEnv())->timeout(3600)->run($command);
        if ($result->failed()) {
            throw new RuntimeException($command[0].' failed: '.trim($result->errorOutput()));
        }
    }
}
