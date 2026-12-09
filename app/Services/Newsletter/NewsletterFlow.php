<?php

namespace App\Services\Newsletter;

use App\Mail\NewsletterMail;
use App\Models\Newsletter;
use App\Models\NewsletterDelivery;
use App\Models\Subscriber;
use App\Models\User;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * The steps a person takes with a newsletter: write (a draft), send a test to themselves, approve with
 * a send time, and cancel if needed. The rules live here, not in the panel, so they hold everywhere.
 *
 * Decision: the person who writes the newsletter may also approve it; the test mail in their own
 * mailbox is the check. Why: marketing is one person, and a second approver would just be waiting time.
 */
final class NewsletterFlow
{
    /** How many addresses would get it if it were sent now. */
    public function audience(Newsletter $newsletter): int
    {
        return $newsletter->isReconfirm()
            ? Subscriber::where('status', Subscriber::PENDING)->where('source', Subscriber::FROM_IMPORT_RECONFIRM)->whereNull('confirm_sent_at')->whereNotNull('email')->count()
            : Subscriber::subscribed()->count();
    }

    /** The newsletter exactly as a subscriber gets it, to the staff member's own address. */
    public function sendTest(Newsletter $newsletter, User $staff): void
    {
        $example = new Subscriber(['first_name' => explode(' ', trim((string) $staff->name))[0] ?: null, 'token' => str_repeat('0', 40)]);
        Mail::to($staff->email)->send(new NewsletterMail($newsletter, $example, test: true));
        $newsletter->update(['test_sent_at' => now()]);
    }

    public function approve(Newsletter $newsletter, User $staff, Carbon $sendAt): void
    {
        if (! $newsletter->isEditable()) {
            throw new DomainException('Only a draft can be approved.');
        }
        if ($newsletter->test_sent_at === null) {
            throw new DomainException('Send yourself a test first, and read it in your mailbox.');
        }
        if ($sendAt->lt(now()->subMinute())) {
            throw new DomainException('The send time is in the past.');
        }
        if ($this->audience($newsletter) === 0) {
            throw new DomainException('Nobody would get it: the list for this newsletter is empty.');
        }

        $newsletter->update([
            'status' => Newsletter::SCHEDULED, 'approved_by' => $staff->id, 'approved_at' => now(), 'send_at' => $sendAt,
        ]);
    }

    /** Before the send: back to a draft. During the send: stop, the rest is not sent. */
    public function cancel(Newsletter $newsletter): void
    {
        if ($newsletter->status === Newsletter::SCHEDULED) {
            $newsletter->update(['status' => Newsletter::DRAFT, 'approved_by' => null, 'approved_at' => null, 'send_at' => null]);

            return;
        }
        if ($newsletter->status !== Newsletter::SENDING) {
            throw new DomainException('This newsletter is not scheduled or sending.');
        }

        DB::transaction(function () use ($newsletter) {
            $newsletter->deliveries()->whereIn('status', [NewsletterDelivery::QUEUED, NewsletterDelivery::FAILED])
                ->update(['status' => NewsletterDelivery::SKIPPED]);
            $newsletter->update(['status' => Newsletter::CANCELLED, 'finished_at' => now()]);
        });
    }

    /** The one-time mail to the old list. A draft with a ready text; marketing can change it before the test. */
    public function prepareReconfirm(User $staff): Newsletter
    {
        $open = Newsletter::where('kind', Newsletter::RECONFIRM)->whereIn('status', [Newsletter::DRAFT, Newsletter::SCHEDULED, Newsletter::SENDING])->first();
        if ($open !== null) {
            return $open;
        }

        return Newsletter::create([
            'kind' => Newsletter::RECONFIRM,
            'created_by' => $staff->id,
            'subject' => 'Do you still want the LoopCasts newsletter?',
            'body' => "Hi [FIRST_NAME],\n\n"
                .'You are on our newsletter list, but we have no record that you asked for it. We are cleaning up the list, '
                ."and we only want to write to people who want to hear from us.\n\n"
                ."The newsletter: one mail a week with our new videos about automation (n8n, webhooks, AI tools), and now and then a discount.\n\n"
                .'Yasmine, LoopCasts',
        ]);
    }
}
