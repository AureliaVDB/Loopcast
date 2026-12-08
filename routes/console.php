<?php

use App\Services\Monitoring\HealthCheck;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Scheduled jobs. In DDEV the scheduler runs as a daemon (web_extra_daemons in .ddev/config.yaml);
| in production one cron line runs `php artisan schedule:run` every minute.
*/
Schedule::command('backup:run')->dailyAt('02:00')->withoutOverlapping();
Schedule::command('backup:verify')->weeklyOn(0, '04:00')->withoutOverlapping();   // Sunday
Schedule::command('privacy:prune')->dailyAt('03:00')->withoutOverlapping();
Schedule::command('auth:clear-resets')->daily();   // expired password-reset links
Schedule::command('automation:deliver')->everyMinute()->withoutOverlapping();   // events n8n has not received yet
Schedule::command('sanctum:prune-expired --hours=24')->daily();   // expired API tokens
Schedule::command('accountant:export')->quarterlyOn(1, '06:00');   // last quarter's ZIP, ready in Finance > Revenue

// Uptime monitoring (docs/operations.md): the heartbeat proves the scheduler runs; Laravel watches n8n,
// and n8n workflow 7 watches Laravel through GET /api/health.
Schedule::call(fn () => HealthCheck::beat())->everyMinute()->name('monitor:heartbeat');
Schedule::command('monitor:n8n')->everyFiveMinutes()->withoutOverlapping();
