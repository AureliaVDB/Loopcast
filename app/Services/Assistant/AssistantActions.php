<?php

namespace App\Services\Assistant;

use App\Enums\AssistantActionStatus;
use App\Enums\AssistantActionType;
use App\Enums\SubscriptionStatus;
use App\Mail\InvoiceCopy;
use App\Models\AssistantAction;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Invoicing\InvoicePdf;
use App\Services\Privacy\Anonymiser;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;

/**
 * Actions the staff AI assistant may ask for, and the approval that carries them out.
 *
 * The assistant only proposes: propose() writes a row, nothing else. A staff member approves it in the
 * panel (a browser login with two-factor, never the assistant's token). approve() then checks everything
 * again, because the customer or the plan may have changed since, and does the action once.
 *
 * The limits are the safety net when the AI was misled (for example by a customer's mail it read):
 * mail only goes to the address on file, extra access is at most 14 days and once a month per plan,
 * and one person can have at most 20 proposals a day.
 */
final class AssistantActions
{
    public const VALID_HOURS = 24;

    public const DAILY_LIMIT = 20;

    public const MAX_EXTRA_DAYS = 14;

    public const EXTEND_ONCE_PER_DAYS = 30;

    /** A plan that ended longer ago than this is a new sale, not a goodwill gesture. */
    public const EXPIRED_AT_MOST_DAYS = 60;

    /**
     * @param  array<string, mixed>  $params
     *
     * @throws DomainException with a message the assistant can pass on
     */
    public function propose(User $by, AssistantActionType $type, Model $target, array $params, string $reason): AssistantAction
    {
        if (! $type->allows($by)) {
            throw new DomainException('Your role may not ask for this action.');
        }

        $customer = $this->check($type, $target, $params);

        $open = AssistantAction::waiting()->where('type', $type)
            ->where('target_type', $target->getMorphClass())->where('target_id', $target->getKey())->first();
        if ($open !== null) {
            return $open;   // asked twice: the same request, not a second one
        }

        if (AssistantAction::where('requested_by', $by->id)->where('created_at', '>=', today())->count() >= self::DAILY_LIMIT) {
            throw new DomainException('You reached the limit of '.self::DAILY_LIMIT.' assistant requests today. Do the rest in the staff panel.');
        }

        return AssistantAction::create([
            'type' => $type,
            'target_type' => $target->getMorphClass(),
            'target_id' => $target->getKey(),
            'customer_id' => $customer->id,
            'params' => $params === [] ? null : $params,
            'reason' => mb_substr(trim($reason), 0, 300),
            'requested_by' => $by->id,
            'expires_at' => now()->addHours(self::VALID_HOURS),
        ]);
    }

    /** @throws DomainException when it can no longer be done; the action stays as it was */
    public function approve(AssistantAction $action, User $approver): AssistantAction
    {
        if ($action->status === AssistantActionStatus::Pending && ! $action->isWaiting()) {
            $action->update(['status' => AssistantActionStatus::Expired]);
        }

        return DB::transaction(function () use ($action, $approver) {
            /** @var AssistantAction $locked */
            $locked = AssistantAction::whereKey($action->id)->lockForUpdate()->firstOrFail();   // two clicks: the second one waits here, then stops
            if (! $locked->isWaiting()) {
                throw new DomainException("This request is {$locked->shownStatus()->getLabel()}: nothing was done.");
            }
            if (! $locked->type->allows($approver)) {
                throw new DomainException('Your role may not approve this action.');
            }
            $target = $locked->target ?? throw new DomainException('What this request is about no longer exists.');

            $this->check($locked->type, $target, $locked->params ?? []);
            $result = $this->run($locked->type, $target, $locked->params ?? []);

            $locked->update([
                'status' => AssistantActionStatus::Done, 'decided_by' => $approver->id,
                'decided_at' => now(), 'result' => $result,
            ]);

            return $locked;
        });
    }

    public function reject(AssistantAction $action, User $by): AssistantAction
    {
        if (! $action->isWaiting() || ! $action->type->allows($by)) {
            throw new DomainException('This request cannot be rejected any more.');
        }
        $action->update(['status' => AssistantActionStatus::Rejected, 'decided_by' => $by->id, 'decided_at' => now()]);

        return $action;
    }

    /** One line for the approver and the assistant: what will happen, to whom. */
    public function summary(AssistantAction $action): string
    {
        $target = $action->target;
        $who = $action->customer->name ?? 'this customer';

        return match (true) {
            $target instanceof Invoice => "Mail a copy of invoice {$target->number} to {$who} at the address on file",
            $target instanceof User => "Mail {$who} a link to choose a new password",
            $target instanceof Subscription => sprintf('Give %s %d extra days on %s (access until %s, now %s)',
                $who, (int) ($action->params['days'] ?? 0), $target->product->name,
                $this->extendedUntil($target, (int) ($action->params['days'] ?? 0))->format('d/m/Y'),
                $target->ends_on?->format('d/m/Y') ?? '-'),
            default => $action->type->getLabel(),
        };
    }

    /**
     * Is the action still allowed for this target? Returns the customer it is for.
     *
     * @param  array<string, mixed>  $params
     */
    private function check(AssistantActionType $type, Model $target, array $params): Customer
    {
        switch ($type) {
            case AssistantActionType::ResendInvoice:
                if (! $target instanceof Invoice) {
                    break;
                }
                if ($target->is_legacy) {
                    throw new DomainException("Invoice {$target->number} is an old Word invoice without a PDF on the platform: send it by hand.");
                }

                return $this->reachable($target->customer);

            case AssistantActionType::SendPasswordLink:
                if (! $target instanceof User) {
                    break;
                }
                if ($target->disabled_at !== null || $target->isStaff()) {
                    throw new DomainException('This login is disabled or belongs to staff: no password link from the assistant.');
                }
                $customer = Customer::where('user_id', $target->id)->first() ?? throw new DomainException('This login has no customer.');

                return $this->reachable($customer);

            case AssistantActionType::ExtendAccess:
                if (! $target instanceof Subscription) {
                    break;
                }
                $days = $params['days'] ?? null;
                if (! is_int($days) || $days < 1 || $days > self::MAX_EXTRA_DAYS) {
                    throw new DomainException('Extra access is 1 to '.self::MAX_EXTRA_DAYS.' days. Anything longer is done by hand in the panel.');
                }
                if ($target->ends_on === null || ! in_array($target->status, [SubscriptionStatus::Active, SubscriptionStatus::Expired], true)) {
                    throw new DomainException('Only an active or recently expired plan with an end date can get extra days (not a cancelled, unpaid or monthly plan).');
                }
                if ($target->ends_on->lt(today()->subDays(self::EXPIRED_AT_MOST_DAYS))) {
                    throw new DomainException('This plan ended more than '.self::EXPIRED_AT_MOST_DAYS.' days ago: that is a new order, not extra days.');
                }
                $recent = AssistantAction::where('type', AssistantActionType::ExtendAccess)->where('status', AssistantActionStatus::Done)
                    ->where('target_type', $target->getMorphClass())->where('target_id', $target->id)
                    ->where('decided_at', '>=', now()->subDays(self::EXTEND_ONCE_PER_DAYS))->exists();
                if ($recent) {
                    throw new DomainException('This plan already got extra days in the last '.self::EXTEND_ONCE_PER_DAYS.' days.');
                }

                return $this->reachable($target->customer);
        }

        throw new DomainException('This request does not fit what it is about.');
    }

    /** A customer we can still write to: not erased, with an address. */
    private function reachable(?Customer $customer): Customer
    {
        if ($customer === null || str_ends_with($customer->email, Anonymiser::ERASED_DOMAIN)) {
            throw new DomainException('This customer was erased or has no e-mail address.');
        }

        return $customer;
    }

    /** @param array<string, mixed> $params */
    private function run(AssistantActionType $type, Model $target, array $params): string
    {
        if ($target instanceof Invoice) {
            $disk = Storage::disk(InvoicePdf::DISK);
            if ($target->pdf_path === null || ! $disk->exists($target->pdf_path)) {
                app(InvoicePdf::class)->render($target);
            }
            Mail::to($target->customer->email)->send(new InvoiceCopy($target));

            return "Invoice {$target->number} sent.";
        }

        if ($target instanceof User) {
            // The normal "forgot password" mail: a link valid for 60 minutes, to the login's own address.
            $status = Password::broker()->sendResetLink(['email' => $target->email]);
            if ($status !== Password::RESET_LINK_SENT) {
                throw new DomainException($status === Password::RESET_THROTTLED
                    ? 'A password link was sent less than a minute ago: wait a minute and approve again.'
                    : 'The password link could not be sent.');
            }

            return 'Password link sent.';
        }

        /** @var Subscription $target */
        $until = $this->extendedUntil($target, (int) $params['days']);
        $from = $target->ends_on?->format('d/m/Y');
        $target->update(['ends_on' => $until, 'status' => SubscriptionStatus::Active]);   // audited like any change in the panel

        return "Access extended from {$from} to {$until->format('d/m/Y')}.";
    }

    /** Extra days count from the end date, or from today when the plan has already ended. */
    private function extendedUntil(Subscription $plan, int $days): Carbon
    {
        $from = $plan->ends_on === null || $plan->ends_on->lt(today()) ? today() : $plan->ends_on->copy();

        return $from->addDays($days);
    }
}
