<?php

namespace App\Services\Backup;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Puts a backup back: the database (in one transaction: it fully succeeds or nothing changes)
 * and the files on their disks. Everything written since the backup is lost, so the command
 * asks first and puts the site in maintenance mode while it runs.
 */
final class BackupRestorer
{
    /** @return array{created_at: string, tables: int, rows: int, files: int} */
    public function summary(string $name): array
    {
        return $this->withOpenedZip($name, function (ZipArchive $zip) {
            $manifest = $this->manifest($zip);

            return [
                'created_at' => (string) $manifest['created_at'],
                'tables' => count($manifest['database']['tables']),
                'rows' => (int) array_sum($manifest['database']['tables']),
                'files' => (int) $manifest['files'],
            ];
        });
    }

    /** @return array{files: int} */
    public function restore(string $name): array
    {
        return $this->withOpenedZip($name, function (ZipArchive $zip, string $work) {
            if (! $zip->extractTo($work, 'database.dump')) {
                throw new RuntimeException('Cannot open the database dump: wrong BACKUP_PASSWORD, or the file is damaged.');
            }

            DB::disconnect();
            $result = Process::env(Backups::pgEnv())->timeout(3600)->run([
                'pg_restore', '--clean', '--if-exists', '--no-owner', '--no-privileges', '--single-transaction', '--exit-on-error',
                ...Backups::pgConnectionArguments(), '--dbname='.config('database.connections.'.config('database.default').'.database'),
                $work.'/database.dump',
            ]);
            if ($result->failed()) {
                throw new RuntimeException('pg_restore failed, the database is unchanged: '.trim($result->errorOutput()));
            }

            $files = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = (string) $zip->getNameIndex($i);
                if (! preg_match('#^files/([a-z0-9]+)/(.+)$#', $entry, $match) || ! in_array($match[1], BackupMaker::FILE_DISKS, true)) {
                    continue;
                }
                $stream = $zip->getStream($entry);
                if ($stream === false) {
                    throw new RuntimeException("Cannot read {$entry} from the backup.");
                }
                Storage::disk($match[1])->writeStream($match[2], $stream);
                fclose($stream);
                $files++;
            }

            return ['files' => $files];
        });
    }

    /**
     * @template T
     *
     * @param  callable(ZipArchive, string): T  $callback
     * @return T
     */
    private function withOpenedZip(string $name, callable $callback): mixed
    {
        $work = Backups::tempDirectory('restore');

        try {
            $zipPath = $work.'/backup.zip';
            $in = Storage::disk(BackupMaker::DISK)->readStream($name);
            if (! is_resource($in)) {
                throw new RuntimeException("There is no backup called {$name}.");
            }
            $out = fopen($zipPath, 'w');
            stream_copy_to_stream($in, $out);
            fclose($in);
            fclose($out);

            $zip = new ZipArchive;
            if ($zip->open($zipPath) !== true) {
                throw new RuntimeException("{$name} is not a readable zip.");
            }
            $zip->setPassword(Backups::password());

            try {
                return $callback($zip, $work);
            } finally {
                $zip->close();
            }
        } finally {
            File::deleteDirectory($work);
        }
    }

    /** @return array<string, mixed> */
    private function manifest(ZipArchive $zip): array
    {
        $json = $zip->getFromName('manifest.json');
        if ($json === false) {
            throw new RuntimeException('Cannot read the backup: wrong BACKUP_PASSWORD, or the file is damaged.');
        }

        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }
}
