<?php

namespace App\Console\Commands;

use App\Mail\MonitoringAlert;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Who watches the watcher: n8n checks the platform (workflow 7), and the platform checks n8n.
 * Runs every 5 minutes. Two failed checks in a row (one blip is not an outage) send one alert;
 * the next good check sends one "back up" mail. Never a mail every 5 minutes.
 */
class MonitorN8nCommand extends Command
{
    public const STATE_KEY = 'monitor:n8n';

    /** Failed checks in a row before the alert. */
    public const FAILURES_BEFORE_ALERT = 2;

    protected $signature = 'monitor:n8n';

    protected $description = 'Check that n8n answers; mail the admin when it is down and when it is back';

    public function handle(): int
    {
        $up = $this->n8nAnswers();
        /** @var array{failures: int, alerted: bool, since: ?string} $state */
        $state = Cache::get(self::STATE_KEY, ['failures' => 0, 'alerted' => false, 'since' => null]);

        if ($up) {
            if ($state['alerted']) {
                $this->mailAdmin('n8n is back up', "n8n answers again.\n\nIt was down since {$state['since']}. Workflows that should have run in the meantime:\n- events the platform could not deliver are sent again by itself (Settings > Automation events)\n- scheduled workflows (billing round, support mail) run at their next time; run `ddev artisan billing:run` if this morning's round was missed.");
            }
            Cache::forever(self::STATE_KEY, ['failures' => 0, 'alerted' => false, 'since' => null]);
            $this->info('n8n: up');

            return self::SUCCESS;
        }

        $state['failures']++;
        $state['since'] ??= now()->format('d/m/Y H:i');
        if ($state['failures'] >= self::FAILURES_BEFORE_ALERT && ! $state['alerted']) {
            $this->mailAdmin('n8n is down', "n8n has not answered since {$state['since']} ({$state['failures']} checks in a row).\n\nWhile it is down: no onboarding or renewal mails, no support mail intake, no bank import, and no uptime checks of the platform.\nThe platform itself keeps working: orders, payments, access and invoices do not depend on n8n.\n\nWhat to do: `ddev describe` (is the n8n container running?), then `ddev restart`.\nYou get one more mail when it is back.");
            $state['alerted'] = true;
        }
        Cache::forever(self::STATE_KEY, $state);
        Log::warning('n8n does not answer', ['failures' => $state['failures']]);
        $this->warn("n8n: down ({$state['failures']} checks in a row)");

        return self::FAILURE;
    }

    private function n8nAnswers(): bool
    {
        try {
            return Http::timeout(5)->get((string) config('loopcast.n8n.health_url'))->successful();
        } catch (Throwable) {
            return false;
        }
    }

    private function mailAdmin(string $subject, string $body): void
    {
        Mail::to((string) config('loopcast.monitoring.alert_to'))->send(new MonitoringAlert($subject, $body));
    }
}
