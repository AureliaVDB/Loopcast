<?php

namespace App\Services\Privacy;

use App\Enums\DataRequestStatus;
use App\Enums\DataRequestType;
use App\Enums\SubscriptionStatus;
use App\Mail\DataRequestHandled;
use App\Models\AssistantAction;
use App\Models\Customer;
use App\Models\DataRequest;
use App\Models\HelpQuestion;
use App\Models\Order;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Models\SubscriptionSeat;
use App\Models\Ticket;
use App\Models\User;
use App\Models\VideoProgress;
use App\Services\Newsletter\SubscriberList;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Spatie\Activitylog\Models\Activity;

/**
 * GDPR right to erasure (article 17), as far as the law allows. Used in two ways:
 * - erase(): a customer asked for it, a staff member carries it out in the panel
 * - eraseInactive(): privacy:prune, for customers inactive for 3 years (storage limitation)
 *
 * Removed or replaced by "erased-..." placeholders: the login, name, e-mail, address,
 * company, VAT and PO number, team seats, viewing progress, open sessions, reset tokens,
 * staff remarks on orders, support tickets (the mails themselves), and the old values of all of these in the audit log.
 *
 * Kept: invoices (with their billing snapshot) and the bank payments that settle them.
 * Belgian accounting law requires 7 years; that legal obligation (article 17(3)(b)) is
 * the reason. Orders and subscriptions stay as anonymous rows, so revenue figures stay right.
 *
 * The audit log is not switched off for nothing: the erasure itself is logged, with who
 * did it and counts only, never the erased values.
 */
final class Anonymiser
{
    public const ERASED_DOMAIN = '@erased.invalid';

    public function erase(DataRequest $request, User $staff, ?string $note = null): DataRequest
    {
        if ($request->type !== DataRequestType::Erasure || $request->status !== DataRequestStatus::Open) {
            throw new DomainException('Only an open erasure request can be carried out.');
        }

        $user = $request->user;
        if ($user === null) {
            throw new DomainException('The login of this request no longer exists.');
        }
        if ($user->isStaff()) {
            throw new DomainException('This is a staff login: remove its roles first, then erase.');
        }

        $address = $user->email;   // the last moment the address is still known, for the confirmation mail
        $counts = $this->inTransaction($user, $user->customer);

        $request->update([
            'status' => DataRequestStatus::Done,
            'handled_by' => $staff->id,
            'handled_at' => now(),
            'outcome' => trim('Personal data erased; invoices and payments kept 7 years (legal obligation). '.($note ?? '')),
        ]);

        activity('privacy')->performedOn($request)->causedBy($staff)->withProperties(['counts' => $counts])->log('personal data erased');

        Mail::to($address)->send(new DataRequestHandled($request));

        return $request;
    }

    /** Retention: the customer was warned 30 days ago and stayed inactive. Recorded as a handled request. */
    public function eraseInactive(Customer $customer): DataRequest
    {
        $user = $customer->user;
        if ($user?->isStaff()) {
            throw new DomainException('This is a staff login: it is never erased automatically.');
        }

        $counts = $this->inTransaction($user, $customer);

        $request = DataRequest::create([
            'user_id' => $user?->id,
            'type' => DataRequestType::Erasure,
            'status' => DataRequestStatus::Done,
            'reason' => 'Retention: no plan, purchase, order or login for 3 years',
            'handled_at' => now(),
            'outcome' => 'Erased automatically after a warning mail; invoices and payments kept 7 years (legal obligation).',
        ]);

        activity('privacy')->performedOn($request)->withProperties(['counts' => $counts])->log('personal data erased (retention)');

        return $request;
    }

    /** @return array<string, int> */
    private function inTransaction(?User $user, ?Customer $customer): array
    {
        return DB::transaction(function () use ($user, $customer) {
            activity()->disableLogging();   // otherwise the log would keep a copy of every erased value

            try {
                return $this->anonymise($user, $customer);
            } finally {
                activity()->enableLogging();
            }
        });
    }

    /** @return array<string, int> */
    private function anonymise(?User $user, ?Customer $customer): array
    {
        $placeholder = fn (string $kind, int $id) => "erased-{$kind}-{$id}".self::ERASED_DOMAIN;
        $emails = array_values(array_filter([$user?->email, $customer?->email]));

        $seats = SubscriptionSeat::query()
            ->where(fn ($query) => $query->whereIn('email', $emails)->when($user, fn ($query) => $query->orWhere('user_id', $user?->id)))
            ->get();
        foreach ($seats as $seat) {
            $seat->forceFill(['email' => $placeholder('seat', $seat->id), 'name' => null, 'user_id' => null, 'removed_on' => $seat->removed_on ?? today()])->save();
        }

        /** @var Collection<int, int> $orderIds */
        $orderIds = collect();
        if ($customer !== null) {
            $orderIds = Order::where('customer_id', $customer->id)->pluck('id');
            Order::whereIn('id', $orderIds)->update(['remark' => null]);
            Subscription::where('customer_id', $customer->id)->where('status', SubscriptionStatus::Active)
                ->update(['status' => SubscriptionStatus::Cancelled, 'cancelled_at' => now()]);

            $customer->forceFill([
                'email' => $placeholder('customer', $customer->id), 'name' => null, 'company' => null,
                'vat_number' => null, 'vat_valid' => null, 'vat_checked_at' => null,
                'street' => null, 'postal_code' => null, 'city' => null, 'po_number' => null,
                'retention_warned_at' => null,
            ])->save();
        }

        // Support tickets hold the customer's own words: they go completely (messages cascade).
        $tickets = Ticket::query()
            ->where(fn ($query) => $query->whereIn('requester_email', $emails)->when($customer, fn ($query) => $query->orWhere('customer_id', $customer?->id)))
            ->delete();

        // Off the newsletter list: the address and name go, the hash stays so it is never mailed again.
        $newsletter = app(SubscriberList::class);
        foreach ($emails as $email) {
            $newsletter->unsubscribeEmail($email, 'erasure');
        }
        if ($customer !== null) {
            Subscriber::where('customer_id', $customer->id)->get()->each(fn (Subscriber $s) => $newsletter->unsubscribe($s, 'erasure'));
        }

        // Requests from the staff AI assistant: the reason the AI wrote may name the customer.
        $assistantActions = $customer !== null ? AssistantAction::where('customer_id', $customer->id)->pluck('id') : collect();
        AssistantAction::whereIn('id', $assistantActions)->delete();

        $progress = 0;
        DB::table('password_reset_tokens')->whereIn('email', $emails)->delete();
        if ($user !== null) {
            $progress = VideoProgress::where('user_id', $user->id)->delete();
            HelpQuestion::where('user_id', $user->id)->delete();   // questions to Ask LoopCasts
            DB::table('sessions')->where('user_id', $user->id)->delete();

            $user->syncRoles([]);
            $user->forceFill([
                'email' => $placeholder('user', $user->id), 'name' => null, 'password' => null,
                'legacy_password_md5' => null, 'remember_token' => null, 'disabled_at' => now(),
                'app_authentication_secret' => null, 'app_authentication_recovery_codes' => null,
            ])->save();
        }

        // Old values in the audit log (e.g. "address changed from ... to ...") are personal data too.
        $subjects = [
            User::class => $user ? [$user->id] : [],
            Customer::class => $customer ? [$customer->id] : [],
            SubscriptionSeat::class => $seats->pluck('id')->all(),
            Order::class => $orderIds->all(),
            AssistantAction::class => $assistantActions->all(),
        ];
        $logged = Activity::query()
            ->where(function ($query) use ($subjects) {
                foreach ($subjects as $type => $ids) {
                    $query->orWhere(fn ($query) => $query->where('subject_type', $type)->whereIn('subject_id', $ids));
                }
            })
            ->update(['properties' => json_encode(['erased' => true])]);

        return ['seats' => $seats->count(), 'orders' => $orderIds->count(), 'progress' => $progress, 'audit_entries' => $logged, 'tickets' => (int) $tickets];
    }
}
