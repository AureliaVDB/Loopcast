<?php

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
