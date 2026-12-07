<?php

namespace App\Services\Backup;

use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/** Shared helpers for making, checking and thinning out backups. */
final class Backups
{
    public static function password(): string
    {
        $password = (string) config('loopcast.backup.password');
        if (strlen($password) < 16) {
            throw new RuntimeException('BACKUP_PASSWORD is not set (at least 16 characters). Without it backups would not be encrypted.');
        }

        return $password;
    }

    /** The backups on the disk, newest first. @return Collection<int, string> */
    public static function all(): Collection
    {
        return collect(Storage::disk(BackupMaker::DISK)->files())
            ->filter(fn (string $file) => preg_match('/^loopcast-backup-\d{4}-\d{2}-\d{2}-\d{6}\.zip$/', $file) === 1)
            ->sortDesc()->values();
    }

    public static function takenAt(string $name): Carbon
    {
        return Carbon::createFromFormat('Y-m-d-His', substr($name, strlen('loopcast-backup-'), 17)) ?: throw new RuntimeException("Not a backup name: {$name}");
    }

    /**
     * Which backups to delete: keep the newest of each day for 7 days, of each week for 4 weeks,
     * and of each month for 12 months. The newest backup is always kept.
     *
     * @param  iterable<string>  $names
     * @return list<string>
     */
    public static function toDelete(iterable $names, Carbon $now): array
    {
        $sorted = collect($names)->sortDesc()->values();
        $keep = $sorted->take(1)->all();

        $rules = [
            ['days' => 7, 'bucket' => fn (Carbon $at) => $at->format('Y-m-d')],
            ['days' => 28, 'bucket' => fn (Carbon $at) => $at->format('o-W')],
            ['days' => 366, 'bucket' => fn (Carbon $at) => $at->format('Y-m')],
        ];
        foreach ($rules as $rule) {
            $seen = [];
            foreach ($sorted as $name) {
                $at = self::takenAt($name);
                if ($at->lt($now->copy()->subDays($rule['days']))) {
                    continue;
                }
                $bucket = $rule['bucket']($at);
                if (! isset($seen[$bucket])) {
                    $seen[$bucket] = true;
                    $keep[] = $name;
                }
            }
        }

        return $sorted->reject(fn (string $name) => in_array($name, $keep, true))->values()->all();
    }

    public static function addEncrypted(ZipArchive $zip, string $path, string $name, string $password): void
    {
        if (! $zip->addFile($path, $name) || ! $zip->setEncryptionName($name, ZipArchive::EM_AES_256, $password)) {
            throw new RuntimeException("Cannot add {$name} to the backup.");
        }
    }

    public static function tempDirectory(string $prefix): string
    {
        $dir = storage_path('framework/'.$prefix.'-'.Str::random(12));
        File::ensureDirectoryExists($dir, 0700);

        return $dir;
    }

    /** A connection of its own (not the app's), to the given database. */
    public static function separateConnection(string $name, string $database): Connection
    {
        $config = config('database.connections.'.config('database.default'));
        config(["database.connections.{$name}" => [...$config, 'database' => $database]]);
        DB::purge($name);

        return DB::connection($name);
    }

    /** @return array<string, string> */
    public static function pgEnv(): array
    {
        return ['PGPASSWORD' => (string) config('database.connections.'.config('database.default').'.password')];
    }

    /** @return list<string> */
    public static function pgConnectionArguments(): array
    {
        $config = config('database.connections.'.config('database.default'));

        return ['--host='.$config['host'], '--port='.$config['port'], '--username='.$config['username']];
    }
}
