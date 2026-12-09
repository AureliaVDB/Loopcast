<?php

namespace App\Listeners;

use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Remembers when each scheduled job last ran and whether it worked, for Settings > Automation overview.
 * It only records: the jobs themselves are not changed. Kept in the cache (one small entry per job).
 */
class RecordScheduledTask
{
    public function handle(ScheduledTaskFinished|ScheduledTaskFailed $event): void
    {
        $failed = $event instanceof ScheduledTaskFailed || ($event->task->exitCode ?? 0) !== 0;

        Cache::forever(self::key($event->task), [
            'at' => now()->toIso8601String(),
            'ok' => ! $failed,
            'seconds' => $event instanceof ScheduledTaskFinished ? round($event->runtime, 1) : null,
            'error' => $event instanceof ScheduledTaskFailed ? Str::limit(class_basename($event->exception).': '.$event->exception->getMessage(), 150) : null,
        ]);
    }

    /** @return array{at: string, ok: bool, seconds: ?float, error: ?string}|null */
    public static function last(Event $task): ?array
    {
        $value = Cache::get(self::key($task));

        return is_array($value) ? $value : null;
    }

    /**
     * "backup:run", "monitor:heartbeat", ...: the same in the scheduler (PHP CLI) and on the web page
     * (PHP-FPM), whose command lines differ in the PHP binary.
     */
    public static function name(Event $task): string
    {
        // ->command is "'/usr/bin/php8.3' 'artisan' backup:run" (no output redirect); a closure has only its name.
        $command = $task->command ?? $task->getSummaryForDisplay();

        return preg_match("/artisan'?\s+(.+)$/", $command, $m) === 1 ? trim($m[1]) : $command;
    }

    private static function key(Event $task): string
    {
        return 'schedule:last:'.sha1(self::name($task));
    }
}
