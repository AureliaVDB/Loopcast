<?php

namespace App\Services\Newsletter;

use App\Mail\NewsletterConfirm;
use App\Models\NewsletterDelivery;
use App\Models\Subscriber;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Every way onto and off the newsletter list. Consent always comes from the person:
 *  - the sign-up form: double opt-in (a confirm mail, then a click)
 *  - the account page: a logged-in customer ticks the box
 *  - the old list: customers stay (soft opt-in), others get one confirm mail (import:subscribers)
 * Unsubscribing removes the address and the name at once; only a hash stays.
 */
final class SubscriberList
{
    /** No second confirm mail within this many minutes: the form cannot be used to flood someone's mailbox. */
    public const RESEND_AFTER_MINUTES = 10;

    /**
     * The sign-up form. Always the same answer for the visitor, so the form does not reveal who is on the list.
     */
    public function signup(string $email, ?string $firstName): void
    {
        $email = mb_strtolower(trim($email));
        $subscriber = Subscriber::findByEmail($email);

        if ($subscriber?->status === Subscriber::SUBSCRIBED) {
            return;
        }
        if ($subscriber?->confirm_sent_at?->gt(now()->subMinutes(self::RESEND_AFTER_MINUTES))) {
            return;
        }

        $subscriber ??= new Subscriber(['email_hash' => Subscriber::hash($email), 'token' => Subscriber::newToken()]);
        $subscriber->fill([
            'email' => $email,
            'first_name' => $firstName !== null && trim($firstName) !== '' ? trim($firstName) : $subscriber->first_name,
            'status' => Subscriber::PENDING,
            // An address from the old list that signs up itself is a sign-up now: it gets the 7-day limit.
            'source' => Subscriber::FROM_SIGNUP,
            'unsubscribed_at' => null,
            'unsubscribe_reason' => null,
            'unsubscribed_after_id' => null,
            'confirm_sent_at' => now(),
        ])->save();

        Mail::to($email)->send(new NewsletterConfirm($subscriber));
    }

    /** The click on a confirm link: from a sign-up, or from the mail to the old list. */
    public function confirm(Subscriber $subscriber): bool
    {
        if ($subscriber->status !== Subscriber::PENDING || $subscriber->email === null) {
            return $subscriber->status === Subscriber::SUBSCRIBED;
        }

        $subscriber->update([
            'status' => Subscriber::SUBSCRIBED,
            'consent_at' => now(),
            'consent_note' => $subscriber->source === Subscriber::FROM_IMPORT_RECONFIRM
                ? 'confirmed with the link in the mail to the old list'
                : 'double opt-in: signed up, then clicked the confirm link',
        ]);

        return true;
    }

    /**
     * Off the list: e-mail and name go at once. Reasons: link, one-click (the mail client's button),
     * reply (old inbox), staff, account, erasure, not confirmed.
     */
    public function unsubscribe(Subscriber $subscriber, string $reason, ?int $afterNewsletterId = null): void
    {
        if ($subscriber->status === Subscriber::UNSUBSCRIBED) {
            return;
        }

        DB::transaction(function () use ($subscriber, $reason, $afterNewsletterId) {
            $subscriber->update([
                'status' => Subscriber::UNSUBSCRIBED,
                'email' => null,
                'first_name' => null,
                'customer_id' => null,
                'unsubscribed_at' => now(),
                'unsubscribe_reason' => $reason,
                'unsubscribed_after_id' => $afterNewsletterId,
            ]);
            NewsletterDelivery::where('subscriber_id', $subscriber->id)->where('status', NewsletterDelivery::QUEUED)
                ->update(['status' => NewsletterDelivery::SKIPPED]);
        });
    }

    public function unsubscribeEmail(string $email, string $reason): bool
    {
        $subscriber = Subscriber::findByEmail($email);
        if ($subscriber === null) {
            return false;
        }
        $this->unsubscribe($subscriber, $reason);

        return true;
    }

    public function isSubscribed(User $user): bool
    {
        return Subscriber::findByEmail($user->email)?->status === Subscriber::SUBSCRIBED;
    }

    /** The account page checkbox. The customer is logged in, so the address is theirs: no confirm mail needed. */
    public function setFromAccount(User $user, bool $wanted): void
    {
        if (! $wanted) {
            $this->unsubscribeEmail($user->email, 'account');

            return;
        }

        $subscriber = Subscriber::findByEmail($user->email)
            ?? new Subscriber(['email_hash' => Subscriber::hash($user->email), 'token' => Subscriber::newToken(), 'source' => Subscriber::FROM_ACCOUNT]);
        if ($subscriber->status === Subscriber::SUBSCRIBED) {
            return;
        }

        $name = $user->customer->name ?? $user->name;
        $subscriber->fill([
            'email' => mb_strtolower($user->email),
            'first_name' => $subscriber->first_name ?? ($name !== null ? explode(' ', trim($name))[0] : null),
            'customer_id' => $user->customer?->id,
            'status' => Subscriber::SUBSCRIBED,
            'source' => $subscriber->exists ? $subscriber->source : Subscriber::FROM_ACCOUNT,
            'consent_at' => now(),
            'consent_note' => 'ticked the box on the account page',
            'unsubscribed_at' => null,
            'unsubscribe_reason' => null,
            'unsubscribed_after_id' => null,
        ])->save();
    }
}
