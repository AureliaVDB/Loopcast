<?php

namespace App\Services\Newsletter;

use App\Mail\NewsletterMail;
use App\Models\Newsletter;
use App\Models\NewsletterDelivery;
use App\Models\Subscriber;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends approved newsletters, one batch per call (n8n workflow 6 calls once a minute).
 *
 * - The first call after the send time makes one delivery row per recipient: the list is fixed at that
 *   moment. Someone who unsubscribes later in the send is skipped.
 * - Each call sends at most `batch_size` mails (90): the rate limit of the old mail host.
 * - A sent row is never sent again; a failed one is tried again in the next calls, at most 3 times.
 * - Three failures in a row stop the batch: the mail server is probably down. The rest waits for the
 *   next call, and n8n's error workflow tells the admin.
 * - A lock makes sure two calls at the same time never send the same batch twice.
 */
final class NewsletterSender
{
    private const STOP_AFTER_FAILURES_IN_A_ROW = 3;

    /** @return array<string, mixed> */
    public function sendBatch(): array
    {
        return Cache::lock('newsletter:send', 600)->get(fn () => $this->run()) ?? ['status' => 'busy'];
    }

    /** @return array<string, mixed> */
    private function run(): array
    {
        $newsletter = Newsletter::where('status', Newsletter::SENDING)->orderBy('started_at')->first() ?? $this->startDue();
        if ($newsletter === null) {
            return ['status' => 'idle'];
        }

        $batch = ['sent' => 0, 'failed' => 0, 'skipped' => 0];
        $failuresInARow = 0;
        $error = null;
        $maxAttempts = (int) config('loopcast.newsletter.max_attempts');

        $deliveries = $this->open($newsletter, $maxAttempts)->with('subscriber')->orderBy('id')
            ->limit((int) config('loopcast.newsletter.batch_size'))->get();

        foreach ($deliveries as $delivery) {
            $subscriber = $delivery->subscriber;
            if (! $this->stillWanted($newsletter, $subscriber)) {
                $delivery->update(['status' => NewsletterDelivery::SKIPPED]);
                $batch['skipped']++;

                continue;
            }

            try {
                Mail::to((string) $subscriber->email)->send(new NewsletterMail($newsletter, $subscriber));
            } catch (Throwable $e) {
                $delivery->update([
                    'status' => NewsletterDelivery::FAILED,
                    'attempts' => $delivery->attempts + 1,
                    'last_error' => self::describe($e),
                ]);
                $batch['failed']++;
                if (++$failuresInARow >= self::STOP_AFTER_FAILURES_IN_A_ROW) {
                    $error = 'The mail server refused '.self::STOP_AFTER_FAILURES_IN_A_ROW.' mails in a row ('.self::describe($e).'). Sending paused; the next run tries again.';
                    break;
                }

                continue;
            }

            $failuresInARow = 0;
            $delivery->update(['status' => NewsletterDelivery::SENT, 'attempts' => $delivery->attempts + 1, 'sent_at' => now(), 'last_error' => null]);
            if ($newsletter->isReconfirm()) {
                $subscriber->update(['confirm_sent_at' => now()]);
            }
            $batch['sent']++;
        }

        return $this->finish($newsletter, $batch, $maxAttempts, $error);
    }

    /** The oldest approved newsletter whose time has come: fix its recipients and start. */
    private function startDue(): ?Newsletter
    {
        $newsletter = Newsletter::where('status', Newsletter::SCHEDULED)->where('send_at', '<=', now())->orderBy('send_at')->first();
        if ($newsletter === null) {
            return null;
        }

        DB::transaction(function () use ($newsletter) {
            $audience = Subscriber::query()->whereNotNull('email')
                ->when($newsletter->isReconfirm(),
                    fn ($q) => $q->where('status', Subscriber::PENDING)->where('source', Subscriber::FROM_IMPORT_RECONFIRM)->whereNull('confirm_sent_at'),
                    fn ($q) => $q->where('status', Subscriber::SUBSCRIBED));

            // One INSERT ... SELECT: 6,000 rows without loading 6,000 models.
            DB::table('newsletter_deliveries')->insertUsing(
                ['newsletter_id', 'subscriber_id', 'status', 'attempts', 'created_at', 'updated_at'],
                $audience->select([
                    DB::raw((string) (int) $newsletter->id), 'id', DB::raw("'".NewsletterDelivery::QUEUED."'"), DB::raw('0'), DB::raw('now()'), DB::raw('now()'),
                ])->toBase(),
            );

            $newsletter->update([
                'status' => Newsletter::SENDING,
                'started_at' => now(),
                'recipients' => $newsletter->deliveries()->count(),
            ]);
        });

        return $newsletter;
    }

    private function stillWanted(Newsletter $newsletter, Subscriber $subscriber): bool
    {
        if ($subscriber->email === null) {
            return false;
        }

        return $newsletter->isReconfirm()
            ? $subscriber->status === Subscriber::PENDING
            : $subscriber->status === Subscriber::SUBSCRIBED;
    }

    /** @return HasMany<NewsletterDelivery, Newsletter> */
    private function open(Newsletter $newsletter, int $maxAttempts)
    {
        return $newsletter->deliveries()->where(fn ($q) => $q
            ->where('status', NewsletterDelivery::QUEUED)
            ->orWhere(fn ($q) => $q->where('status', NewsletterDelivery::FAILED)->where('attempts', '<', $maxAttempts)));
    }

    /**
     * @param  array{sent: int, failed: int, skipped: int}  $batch
     * @return array<string, mixed>
     */
    private function finish(Newsletter $newsletter, array $batch, int $maxAttempts, ?string $error): array
    {
        $count = fn (string $status) => $newsletter->deliveries()->where('status', $status)->count();
        $remaining = $this->open($newsletter, $maxAttempts)->count();
        $totals = [
            'recipients' => (int) $newsletter->recipients,
            'sent' => $count(NewsletterDelivery::SENT),
            'failed' => $newsletter->deliveries()->where('status', NewsletterDelivery::FAILED)->where('attempts', '>=', $maxAttempts)->count(),
            'skipped' => $count(NewsletterDelivery::SKIPPED),
            'remaining' => $remaining,
        ];

        $finished = $remaining === 0;
        $newsletter->update([
            'sent_count' => $totals['sent'],
            'failed_count' => $totals['failed'],
            ...($finished ? ['status' => Newsletter::SENT, 'finished_at' => now()] : []),
        ]);

        return [
            'status' => $error !== null ? 'error' : ($finished ? 'finished' : 'sending'),
            'newsletter' => ['id' => $newsletter->id, 'kind' => $newsletter->kind, 'subject' => $newsletter->subject],
            'batch' => $batch,
            'totals' => $totals,
            'error' => $error,
            'mail' => $finished ? $this->summary($newsletter, $totals) : null,
        ];
    }

    /**
     * The mail to marketing when a send is done: counts only, no addresses.
     *
     * @param  array<string, int>  $totals
     * @return array{subject: string, text: string}
     */
    private function summary(Newsletter $newsletter, array $totals): array
    {
        $minutes = $newsletter->started_at ? (int) $newsletter->started_at->diffInMinutes(now()) : 0;
        $text = "\"{$newsletter->subject}\" is sent.\n\n"
            ."- sent: {$totals['sent']} of {$totals['recipients']}\n"
            ."- skipped (unsubscribed during the send): {$totals['skipped']}\n"
            ."- failed after {$this->attempts()} tries: {$totals['failed']}\n"
            ."- time: {$minutes} minutes\n\n"
            .($newsletter->isReconfirm()
                ? 'Addresses that do not confirm within '.config('loopcast.newsletter.reconfirm_days')." days are deleted automatically.\n\n"
                : '')
            .'Details and unsubscribes: '.url('/admin/newsletters');

        return ['subject' => "Newsletter sent: {$totals['sent']} mails", 'text' => $text];
    }

    private function attempts(): int
    {
        return (int) config('loopcast.newsletter.max_attempts');
    }

    /** A short reason without the address: SMTP errors often repeat the recipient ("550 jos@... unknown"). */
    private static function describe(Throwable $e): string
    {
        $message = (string) preg_replace('/[^\s<>"]+@[^\s<>"]+/', '[address]', $e->getMessage());

        return Str::limit(class_basename($e).': '.$message, 180);
    }
}
