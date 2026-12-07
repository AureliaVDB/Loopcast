<?php

namespace App\Services\Backup;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * One backup = one encrypted zip (AES-256, password BACKUP_PASSWORD) on the "backups" disk:
 * - database.dump: pg_dump of the whole database (custom format, for pg_restore)
 * - files/s3/...: every object in the MinIO bucket (video files)
 * - files/local/...: the private local disk (invoice PDFs)
 * - manifest.json: when, and how many rows per table and how many files, so a restore can be checked
 *
 * The row counts and the dump come from the same database snapshot, so they always agree,
 * even when orders come in during the backup.
 */
final class BackupMaker
{
    public const DISK = 'backups';

    public const FILE_DISKS = ['s3', 'local'];

    /** @return array{name: string, bytes: int, tables: array<string, int>, files: int} */
    public function run(): array
    {
        $password = Backups::password();
        $work = Backups::tempDirectory('backup');

        try {
            $tables = $this->dumpDatabase($work.'/database.dump');

            $zipPath = $work.'/backup.zip';
            $zip = new ZipArchive;
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Cannot create the backup zip.');
            }

            Backups::addEncrypted($zip, $work.'/database.dump', 'database.dump', $password);
            $files = $this->addFiles($zip, $work, $password);

            $manifest = [
                'created_at' => now()->toIso8601String(),
                'app' => config('app.name'),
                'database' => ['driver' => 'pgsql', 'tables' => $tables],
                'files' => $files,
            ];
            $zip->addFromString('manifest.json', (string) json_encode($manifest, JSON_PRETTY_PRINT));
            $zip->setEncryptionName('manifest.json', ZipArchive::EM_AES_256, $password);

            if (! $zip->close()) {
                throw new RuntimeException('Cannot write the backup zip.');
            }

            $name = 'loopcast-backup-'.now()->format('Y-m-d-His').'.zip';
            $stream = fopen($zipPath, 'r');
            Storage::disk(self::DISK)->writeStream($name, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }

            return ['name' => $name, 'bytes' => (int) filesize($zipPath), 'tables' => $tables, 'files' => $files];
        } finally {
            File::deleteDirectory($work);
        }
    }

    /**
     * Dumps the database and counts the rows inside one read-only snapshot.
     *
     * @return array<string, int>
     */
    private function dumpDatabase(string $path): array
    {
        $connection = Backups::separateConnection('backup_snapshot', (string) config('database.connections.'.config('database.default').'.database'));
        $connection->beginTransaction();

        try {
            $connection->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            $snapshot = (string) $connection->scalar('SELECT pg_export_snapshot()');
            $tables = $this->countRows($connection);

            $result = Process::env(Backups::pgEnv())->timeout(3600)->run([
                'pg_dump', '--format=custom', '--no-owner', '--no-privileges', '--snapshot='.$snapshot,
                ...Backups::pgConnectionArguments(), '--file='.$path, (string) $connection->getDatabaseName(),
            ]);

            if ($result->failed()) {
                throw new RuntimeException('pg_dump failed: '.trim($result->errorOutput()));
            }

            return $tables;
        } finally {
            $connection->rollBack();
            DB::purge('backup_snapshot');
        }
    }

    /** @return array<string, int> */
    public function countRows(Connection $connection): array
    {
        $counts = [];
        foreach ($connection->select("SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename") as $row) {
            $table = (string) $row->tablename;
            $counts[$table] = (int) $connection->scalar('SELECT count(*) FROM "'.str_replace('"', '""', $table).'"');
        }

        return $counts;
    }

    private function addFiles(ZipArchive $zip, string $work, string $password): int
    {
        $count = 0;
        foreach (self::FILE_DISKS as $diskName) {
            $disk = Storage::disk($diskName);
            foreach ($disk->allFiles() as $file) {
                if (str_ends_with($file, '.gitignore') || str_starts_with($file, 'livewire-tmp/')) {   // half-finished uploads
                    continue;
                }
                $copy = $work.'/files/'.$count;
                File::ensureDirectoryExists(dirname($copy));
                $in = $disk->readStream($file);
                if (! is_resource($in)) {
                    throw new RuntimeException("Cannot read {$diskName}:{$file}");
                }
                $out = fopen($copy, 'w');
                stream_copy_to_stream($in, $out);   // streamed: a video never has to fit in memory
                fclose($in);
                fclose($out);

                Backups::addEncrypted($zip, $copy, "files/{$diskName}/{$file}", $password);
                $count++;
            }
        }

        return $count;
    }
}
