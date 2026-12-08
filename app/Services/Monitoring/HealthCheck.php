<?php

namespace App\Services\Monitoring;

use App\Enums\AutomationEventStatus;
use App\Services\Access\VideoUrls;
use App\Services\Backup\Backups;
use App\Services\Invoicing\InvoicePdf;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Is the platform working, beyond "the web server answers"? Each check says ok, warn or fail, with a
 * short reason. Never a secret, a path, a customer or an error text from a library: only what a person
 * needs to know where to look. Used by GET /api/health (n8n workflow 7), `monitor:check` and the panel.
 */
final class HealthCheck
{
    public const OK = 'ok';

    public const WARN = 'warn';

    public const FAIL = 'fail';

    public const HEARTBEAT_KEY = 'monitor:scheduler-heartbeat';

    /** @return array{status: string, checked_at: string, checks: array<string, array{status: string, detail: string}>} */
    public function run(): array
    {
        $checks = [
            'database' => $this->guard(fn () => $this->database()),
            'storage' => $this->guard(fn () => $this->storage()),
            'video storage' => $this->guard(fn () => $this->videoStorage()),
            'scheduler' => $this->guard(fn () => $this->scheduler()),
            'backup' => $this->guard(fn () => $this->backup()),
            'events to n8n' => $this->guard(fn () => $this->outbox()),
        ];

        $statuses = array_column($checks, 'status');
        $status = in_array(self::FAIL, $statuses, true) ? 'down' : (in_array(self::WARN, $statuses, true) ? 'degraded' : 'ok');

        return ['status' => $status, 'checked_at' => now()->toIso8601String(), 'checks' => $checks];
    }

    /** Written every minute by the scheduler; the check reads its age. */
    public static function beat(): void
    {
        Cache::forever(self::HEARTBEAT_KEY, now()->getTimestamp());
    }

    /** @return array{status: string, detail: string} */
    private function database(): array
    {
        $start = microtime(true);
        DB::select('select 1');
        $ms = (int) round((microtime(true) - $start) * 1000);

        return $ms > 1000 ? $this->result(self::WARN, "slow: {$ms} ms") : $this->result(self::OK, "{$ms} ms");
    }

    /**
     * Invoice PDFs and exports live here: write, read back and delete a probe file.
     *
     * @return array{status: string, detail: string}
     */
    private function storage(): array
    {
        $disk = Storage::disk(InvoicePdf::DISK);
        $probe = 'health/'.Str::random(12).'.txt';
        $disk->put($probe, 'ok');
        $read = $disk->get($probe);
        $disk->delete($probe);

        return $read === 'ok' ? $this->result(self::OK, 'write and read') : $this->result(self::FAIL, 'cannot write or read files');
    }

    /** @return array{status: string, detail: string} */
    private function videoStorage(): array
    {
        $disk = Storage::disk(VideoUrls::DISK);
        if ($disk instanceof AwsS3V3Adapter) {
            // The disk swallows errors ("throw" => false), so ask the bucket itself; throws when MinIO / S3 cannot be reached.
            $disk->getClient()->headBucket([
                'Bucket' => (string) ($disk->getConfig()['bucket'] ?? ''),
                '@http' => ['connect_timeout' => 2, 'timeout' => 5],
            ]);
        } else {
            $disk->exists('health-probe');
        }

        return $this->result(self::OK, 'reachable');
    }

    /** @return array{status: string, detail: string} */
    private function scheduler(): array
    {
        $beat = Cache::get(self::HEARTBEAT_KEY);
        if (! is_numeric($beat)) {
            return $this->result(self::FAIL, 'no heartbeat yet: is the scheduler running?');
        }

        $minutes = (int) floor((now()->getTimestamp() - (int) $beat) / 60);
        $max = (int) config('loopcast.monitoring.scheduler_max_age_minutes');

        return $minutes > $max
            ? $this->result(self::FAIL, "last heartbeat {$minutes} min ago: nightly backups and clean-ups do not run")
            : $this->result(self::OK, 'running');
    }

    /** @return array{status: string, detail: string} */
    private function backup(): array
    {
        $newest = Backups::all()->first();
        if ($newest === null) {
            return $this->result(self::FAIL, 'no backup found');
        }

        $hours = (int) Backups::takenAt($newest)->diffInHours(now());
        $max = (int) config('loopcast.monitoring.backup_max_age_hours');

        return $hours > $max
            ? $this->result(self::FAIL, "newest backup is {$hours} h old")
            : $this->result(self::OK, "newest backup {$hours} h old");
    }

    /**
     * Events n8n never received after every retry: a workflow did not start.
     *
     * @return array{status: string, detail: string}
     */
    private function outbox(): array
    {
        $failed = DB::table('automation_events')->where('status', AutomationEventStatus::Failed->value)->count();
        $stuck = DB::table('automation_events')->where('status', AutomationEventStatus::Pending->value)
            ->where('created_at', '<', Carbon::now()->subHour())->count();

        if ($failed > 0) {
            return $this->result(self::WARN, "{$failed} failed: send them again in Settings > Automation events");
        }

        return $stuck > 0 ? $this->result(self::WARN, "{$stuck} waiting for more than an hour: is n8n up?") : $this->result(self::OK, 'all delivered');
    }

    /**
     * A check that throws is a failed check. The exception goes to the log, not to the answer:
     * library messages can hold host names or keys.
     *
     * @param  callable(): array{status: string, detail: string}  $check
     * @return array{status: string, detail: string}
     */
    private function guard(callable $check): array
    {
        try {
            return $check();
        } catch (Throwable $e) {
            report($e);

            return $this->result(self::FAIL, 'not reachable (details in the log)');
        }
    }

    /** @return array{status: string, detail: string} */
    private function result(string $status, string $detail): array
    {
        return ['status' => $status, 'detail' => $detail];
    }
}
