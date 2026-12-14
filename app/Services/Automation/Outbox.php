<?php

namespace App\Services\Automation;

use App\Enums\AutomationEventStatus;
use App\Models\AutomationEvent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Laravel -> n8n. A domain event is first written to automation_events (the outbox), then sent.
 * When n8n is down or answers with an error, the scheduler tries again (automation:deliver)
 * after 1, 5, 15, 60 and 240 minutes; after that the event is "failed" and shows up in the panel.
 *
 * What is sent: only the event id and type, with a shared secret in a header. n8n then fetches
 * the details with its own API token. So a forged call to the n8n webhook (without the secret)
 * is refused, and even a leaked webhook secret gives no customer data.
 */
final class Outbox
{
    /** Minutes to wait after each failed try. One more failure after the last step = failed. */
    public const BACKOFF_MINUTES = [1, 5, 15, 60, 240];

    /** How long a sender holds an event it is posting (the HTTP call itself times out after 5 s). */
    public const CLAIM_MINUTES = 2;

    public function record(string $type, Model $subject): AutomationEvent
    {
        return AutomationEvent::create([
            'type' => $type,
            'subject_type' => $subject::class,
            'subject_id' => $subject->getKey(),
            'next_attempt_at' => now(),
        ]);
    }

    public function deliver(AutomationEvent $event): bool
    {
        if ($event->status !== AutomationEventStatus::Pending) {
            return $event->status === AutomationEventStatus::Delivered;
        }

        // Claim the event in one atomic update before sending. Two senders can run at the same
        // moment (the job after a payment and the scheduled automation:deliver); only the one
        // that wins the claim posts it, so n8n never runs a workflow twice for one event. If this
        // process dies after the claim, the event is due again when the claim runs out.
        $claimed = AutomationEvent::whereKey($event->id)
            ->where('status', AutomationEventStatus::Pending)
            ->where('attempts', $event->attempts)
            ->where('next_attempt_at', '<=', now())
            ->update(['next_attempt_at' => now()->addMinutes(self::CLAIM_MINUTES)]);
        if ($claimed === 0) {
            return false;   // another sender has it, or it is not due
        }

        $url = self::webhookUrl($event->type);
        $secret = (string) config('loopcast.n8n.webhook_secret');
        $attempt = $event->attempts + 1;

        try {
            if ($url === null || $secret === '') {
                throw new \RuntimeException('n8n is not configured (N8N_WEBHOOK_SECRET, or no webhook for '.$event->type.'). Run `ddev n8n-setup`.');
            }

            $response = Http::timeout(5)
                ->withHeaders(['X-Loopcast-Token' => $secret, 'X-Loopcast-Event' => $event->type])
                ->acceptJson()
                ->post($url, ['event' => $event->uuid, 'type' => $event->type, 'attempt' => $attempt]);

            if ($response->failed()) {
                throw new \RuntimeException("n8n answered HTTP {$response->status()}");
            }
        } catch (Throwable $e) {
            $gaveUp = $attempt > count(self::BACKOFF_MINUTES);
            $event->update([
                'attempts' => $attempt,
                'last_error' => mb_substr($e->getMessage(), 0, 1000),
                'status' => $gaveUp ? AutomationEventStatus::Failed : AutomationEventStatus::Pending,
                'next_attempt_at' => $gaveUp ? null : now()->addMinutes(self::BACKOFF_MINUTES[$attempt - 1]),
            ]);
            Log::log($gaveUp ? 'error' : 'warning', 'Automation event not delivered', ['event' => $event->uuid, 'type' => $event->type, 'attempt' => $attempt, 'error' => $e->getMessage()]);

            return false;
        }

        $event->update([
            'attempts' => $attempt, 'status' => AutomationEventStatus::Delivered,
            'delivered_at' => now(), 'next_attempt_at' => null, 'last_error' => null,
        ]);

        return true;
    }

    /** Send every event that is due. Returns [delivered, still failing]. @return array{int, int} */
    public function deliverDue(int $limit = 100): array
    {
        $delivered = $failing = 0;
        AutomationEvent::where('status', AutomationEventStatus::Pending)
            ->where('next_attempt_at', '<=', now())
            ->orderBy('id')->limit($limit)->get()
            ->each(function (AutomationEvent $event) use (&$delivered, &$failing) {
                $this->deliver($event) ? $delivered++ : $failing++;
            });

        return [$delivered, $failing];
    }

    /** Staff: "send again" on a failed event (n8n was fixed). */
    public function retry(AutomationEvent $event): bool
    {
        $event->update(['status' => AutomationEventStatus::Pending, 'attempts' => 0, 'next_attempt_at' => now()]);

        return $this->deliver($event->refresh());
    }

    public static function webhookUrl(string $type): ?string
    {
        $path = config('loopcast.n8n.webhooks')[$type] ?? null;   // not config("...{$type}"): event types contain dots

        return $path ? rtrim((string) config('loopcast.n8n.webhook_base_url'), '/').'/'.$path : null;
    }
}
