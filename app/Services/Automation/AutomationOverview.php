<?php

namespace App\Services\Automation;

use App\Console\Commands\AutomationCredentialsCommand;
use App\Console\Commands\MonitorN8nCommand;
use App\Enums\AutomationEventStatus;
use App\Enums\AutomationRunStatus;
use App\Listeners\RecordScheduledTask;
use App\Models\AutomationEvent;
use App\Models\AutomationRun;
use App\Models\BankStatement;
use App\Models\BillingNotice;
use App\Models\Newsletter;
use App\Models\NewsletterDelivery;
use App\Models\SocialPost;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Everything that runs by itself, on one page (Settings > Automation overview). Read-only: it only
 * looks at what is already recorded, and changes nothing.
 *
 * - n8n workflows: read from n8n/workflows/*.json (name, trigger), so the page always matches the
 *   workflows that are imported. "Last seen" is the last call with that workflow's own API token;
 *   the last result and failures come from the run reports; "today" from what the workflow produced.
 * - Laravel's scheduled jobs: from the schedule itself, with the last run that
 *   App\Listeners\RecordScheduledTask remembered.
 */
final class AutomationOverview
{
    public const LATE = 'late';

    public const OK = 'ok';

    public const FAILING = 'failing';

    public const WAITING = 'waiting';   // event-driven or rare: no "late" possible

    /** @return list<array<string, mixed>> */
    public function workflows(?Carbon $now = null): array
    {
        $now ??= now();
        // Look the n8n login up; AutomationTokens::user() would create it, and this page only reads.
        $n8nUser = User::where('email', AutomationTokens::USER_EMAIL)->first();
        $tokens = $n8nUser === null ? collect() : PersonalAccessToken::where('tokenable_id', $n8nUser->id)
            ->where('tokenable_type', $n8nUser->getMorphClass())
            ->pluck('last_used_at', 'name');
        $credentialToWorkflow = array_flip(array_intersect_key(
            AutomationCredentialsCommand::CREDENTIAL_IDS, AutomationTokens::WORKFLOWS,
        ));

        $rows = [];
        foreach (File::glob(base_path('n8n/workflows/*.json')) as $file) {
            $json = json_decode((string) File::get($file), true);
            if (! is_array($json) || ! isset($json['name'], $json['nodes'])) {
                continue;
            }

            $key = null;
            foreach ($json['nodes'] as $node) {
                foreach ($node['credentials'] ?? [] as $credential) {
                    $key ??= $credentialToWorkflow[$credential['id'] ?? ''] ?? null;
                }
            }

            [$trigger, $maxGapMinutes] = $this->trigger($json['nodes']);
            // "Late" only means something when every run calls the platform first. Workflow 3 polls the
            // mailbox and only calls the platform when there is mail: no call is not a missed run.
            if (! $this->callsPlatformFirst($json)) {
                $maxGapMinutes = null;
            }
            $lastRun = AutomationRun::where('workflow', $json['name'])->latest('id')->first();
            // The token's last call, or the last run report: `ddev n8n-setup` issues new tokens, which start unused.
            $lastSeen = collect([
                $key !== null && $tokens->get("n8n:{$key}") !== null ? Carbon::parse($tokens->get("n8n:{$key}")) : null,
                $lastRun?->created_at,
            ])->filter()->max();
            $failuresToday = AutomationRun::where('workflow', $json['name'])->where('status', AutomationRunStatus::Error)
                ->where('created_at', '>=', $now->copy()->startOfDay())->count();

            $state = match (true) {
                $lastRun?->status === AutomationRunStatus::Error && $lastRun->created_at->gt($now->copy()->subDay()) => self::FAILING,
                $maxGapMinutes === null => self::WAITING,
                $lastSeen === null || $lastSeen->lt($now->copy()->subMinutes($maxGapMinutes)) => self::LATE,
                default => self::OK,
            };

            $rows[] = [
                'name' => $json['name'],
                'trigger' => $trigger,
                'last_seen' => $lastSeen,
                'last_run' => $lastRun,
                'failures_today' => $failuresToday,
                'today' => $key === null ? null : $this->today($key, $now),
                'state' => $state,
            ];
        }

        usort($rows, fn (array $a, array $b) => strnatcmp($a['name'], $b['name']));

        return $rows;
    }

    /** @return list<array{name: string, when: string, next: Carbon, last: ?array<string, mixed>, state: string}> */
    public function scheduledJobs(?Carbon $now = null): array
    {
        $now ??= now();

        return collect(app(Schedule::class)->events())
            ->map(function (ScheduledEvent $task) use ($now) {
                $last = RecordScheduledTask::last($task);
                $next = Carbon::instance($task->nextRunDate($now));

                return [
                    'name' => RecordScheduledTask::name($task),
                    'when' => $task->expression,
                    'next' => $next,
                    'last' => $last,
                    'state' => match (true) {
                        $last === null => self::WAITING,
                        ! $last['ok'] => self::FAILING,
                        default => self::OK,
                    },
                ];
            })
            ->sortBy('next')->values()->all();
    }

    /** @return array{pending: int, failed: int, n8n_up: bool} */
    public function outbox(): array
    {
        $n8n = cache()->get(MonitorN8nCommand::STATE_KEY, ['failures' => 0]);

        return [
            'pending' => AutomationEvent::where('status', AutomationEventStatus::Pending)->count(),
            'failed' => AutomationEvent::where('status', AutomationEventStatus::Failed)->count(),
            'n8n_up' => (int) ($n8n['failures'] ?? 0) === 0,
        ];
    }

    /**
     * The trigger in words (the trigger nodes' own names), and how long a gap is normal.
     *
     * @param  list<array<string, mixed>>  $nodes
     * @return array{0: string, 1: ?int} minutes, or null when it only runs on an event
     */
    private function trigger(array $nodes): array
    {
        $names = [];
        $gap = null;
        foreach ($nodes as $node) {
            $type = (string) ($node['type'] ?? '');
            if ($type === 'n8n-nodes-base.scheduleTrigger') {
                $names[] = (string) $node['name'];
                foreach ($node['parameters']['rule']['interval'] ?? [] as $interval) {
                    $minutes = match ($interval['field'] ?? null) {
                        'minutes' => (int) ($interval['minutesInterval'] ?? 1),
                        'weeks' => 7 * 24 * 60,
                        default => 24 * 60,
                    };
                    $gap = min($gap ?? PHP_INT_MAX, $minutes);
                }
            } elseif ($type === 'n8n-nodes-base.webhook') {
                $names[] = 'on an event from the platform';
            } elseif ($type === 'n8n-nodes-base.errorTrigger') {
                $names[] = 'when another workflow fails';
            }
        }

        // Late = three times the normal gap missed (every minute: after 3 minutes); a daily or weekly one
        // two hours after its run was due (daily: 26 hours, weekly: 7 days and 2 hours).
        $late = $gap === null ? null : ($gap >= 24 * 60 ? $gap + 120 : max(3, $gap * 3));

        return [implode(', ', $names) ?: '?', $late];
    }

    /**
     * Does the step right after the timer call the platform's API? Then every run leaves a trace (the token's last use).
     *
     * @param  array<string, mixed>  $workflow
     */
    private function callsPlatformFirst(array $workflow): bool
    {
        $nodes = collect($workflow['nodes'])->keyBy('name');
        foreach ($nodes as $name => $node) {
            if (($node['type'] ?? '') !== 'n8n-nodes-base.scheduleTrigger') {
                continue;
            }
            $next = $workflow['connections'][$name]['main'][0][0]['node'] ?? null;
            $url = (string) ($nodes[$next]['parameters']['url'] ?? '');
            if (! str_contains($url, '//web/api/')) {
                return false;
            }
        }

        return true;
    }

    /** What the workflow produced today, in a few words. Counts only. */
    private function today(string $workflow, Carbon $now): ?string
    {
        $since = $now->copy()->startOfDay();

        return match ($workflow) {
            'onboarding' => AutomationEvent::where('type', 'order.paid')->where('processed_at', '>=', $since)->count().' orders onboarded',
            'billing' => BillingNotice::where('status', BillingNotice::SENT)->where('sent_at', '>=', $since)->count().' billing mails sent',
            'support' => Ticket::whereNull('legacy_ref')->where('created_at', '>=', $since)->count().' mails turned into tickets',
            'social' => SocialPost::whereNotNull('automation_event_id')->where('created_at', '>=', $since)->distinct()->count('video_id').' lessons drafted for social media',
            'bank' => BankStatement::where('imported_at', '>=', $since)->count().' bank statements imported',
            'newsletter' => $this->newsletterToday($since),
            'kpi' => AutomationRun::where('workflow', 'like', '9 %')->where('status', AutomationRunStatus::Success)
                ->where('created_at', '>=', $since)->exists() ? 'week report sent' : 'no report today',
            'errors' => AutomationRun::where('status', AutomationRunStatus::Error)->where('created_at', '>=', $since)->count().' failures reported',
            default => null,
        };
    }

    private function newsletterToday(Carbon $since): string
    {
        $sent = NewsletterDelivery::where('status', NewsletterDelivery::SENT)->where('sent_at', '>=', $since)->count();
        $sending = Newsletter::where('status', Newsletter::SENDING)->first();
        $next = Newsletter::where('status', Newsletter::SCHEDULED)->orderBy('send_at')->first();

        return "{$sent} newsletter mails sent"
            .($sending ? " · sending now: {$sending->sent_count} of {$sending->recipients}" : '')
            .($next?->send_at ? ' · next: '.$next->send_at->format('d/m H:i') : '');
    }
}
