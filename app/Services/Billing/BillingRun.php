<?php

namespace App\Services\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\NoticeType;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\ProductType;
use App\Enums\SubscriptionStatus;
use App\Models\BillingNotice;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Subscription;
use App\Services\Invoicing\InvoiceIssuer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The daily billing round (started by n8n workflow 2, or `billing:run`). Laravel decides,
 * because invoices and access must be right; n8n only sends the mails this creates.
 * Safe to run more than once a day: every step checks what was already done.
 *
 * Decided with the user (2026-12-07):
 * - yearly and team plans: a renewal invoice 30 days before the end (due around the end date),
 *   reminders 14 days before and on the last day; a plan that is not renewed is credited
 * - monthly plans: on the 1st, an invoice for the month; access continues while that invoice is
 *   within its payment term
 * - unpaid invoices: a friendly reminder at 7 days overdue, a firm one at 21; finance gets a
 *   weekly list of everything 30+ days overdue to follow up in person
 * - unpaid renewal: access stops at the plan's end; a team gets 14 days of grace
 */
final class BillingRun
{
    public const RENEW_DAYS_AHEAD = 30;

    public const RENEWAL_REMINDER_DAYS = 14;

    public const TEAM_GRACE_DAYS = 14;

    public const FRIENDLY_REMINDER_DAYS = 7;

    public const FIRM_REMINDER_DAYS = 21;

    public const FINANCE_LIST_DAYS = 30;

    /** Invoices that still wait for money. */
    private const UNPAID = [InvoiceStatus::Open, InvoiceStatus::PartiallyPaid];

    public function __construct(private readonly InvoiceIssuer $invoices) {}

    /** @return array<string, int> what was done (for n8n, the log and the command) */
    public function run(?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();

        $counts = [
            'credited_not_renewing' => $this->creditStopped($today),
            'renewal_invoices' => $this->renewYearly($today),
            'monthly_invoices' => $this->billMonthly($today),
            'renewal_reminders' => $this->remindRenewals($today),
            'overdue_reminders' => $this->remindOverdue($today),
            'team_grace_started' => $this->startTeamGrace($today),
            'expired' => $this->expire($today),
        ];
        $counts['notices_dropped'] = $this->dropStaleNotices();
        $counts['notices_pending'] = BillingNotice::where('status', BillingNotice::PENDING)->count();

        Log::info('billing round', ['date' => $today->toDateString(), ...$counts]);

        return $counts;
    }

    /** Yearly and team plans ending within 30 days, not stopped, with no renewal invoice yet. */
    private function renewYearly(CarbonImmutable $today): int
    {
        $due = Subscription::query()
            ->where('status', SubscriptionStatus::Active)->where('renews', true)
            ->whereHas('product', fn (Builder $q) => $q->whereIn('type', [ProductType::Yearly, ProductType::Team]))
            ->whereNotNull('ends_on')
            ->whereBetween('ends_on', [$today->toDateString(), $today->addDays(self::RENEW_DAYS_AHEAD)->toDateString()])
            ->whereDoesntHave('renewalOrders', fn (Builder $q) => $q->whereColumn('orders.period_ends_on', '>', 'subscriptions.ends_on')
                ->where('status', '!=', OrderStatus::Cancelled))
            ->get();

        $made = 0;
        foreach ($due as $subscription) {
            $periodEnd = CarbonImmutable::parse($subscription->ends_on)->addMonthsNoOverflow(12);
            $invoice = $this->invoiceRenewal($subscription, $periodEnd, $today);
            if ($invoice !== null) {
                $this->notice(NoticeType::RenewalInvoice, $invoice);
                $made++;
            }
        }

        return $made;
    }

    /**
     * Monthly plans whose paid period ends this month (and that were still running at its
     * start). The new period ends at the end of this month, or one month after the current
     * end if that is later (a plan bought on the 10th keeps its own rhythm).
     */
    private function billMonthly(CarbonImmutable $today): int
    {
        $monthStart = $today->startOfMonth();
        $monthEnd = $today->endOfMonth()->startOfDay();

        $due = Subscription::query()
            ->where('status', SubscriptionStatus::Active)->where('renews', true)
            ->whereHas('product', fn (Builder $q) => $q->where('type', ProductType::Monthly))
            ->whereNotNull('ends_on')
            ->where('ends_on', '>=', $monthStart->subDay()->toDateString())
            ->where('ends_on', '<', $monthEnd->toDateString())
            ->whereDoesntHave('renewalOrders', fn (Builder $q) => $q->whereColumn('orders.period_ends_on', '>', 'subscriptions.ends_on')
                ->where('status', '!=', OrderStatus::Cancelled))
            ->get();

        $made = 0;
        foreach ($due as $subscription) {
            $oneMonthOn = CarbonImmutable::parse($subscription->ends_on)->addMonthNoOverflow();
            $periodEnd = $oneMonthOn->greaterThan($monthEnd) ? $oneMonthOn : $monthEnd;
            $invoice = $this->invoiceRenewal($subscription, $periodEnd, $today);
            if ($invoice !== null) {
                // Monthly customers keep watching while this invoice is within its payment term.
                $subscription->update(['grace_until' => $invoice->due_on->toDateString()]);
                $this->notice(NoticeType::MonthlyInvoice, $invoice);
                $made++;
            }
        }

        return $made;
    }

    private function invoiceRenewal(Subscription $subscription, CarbonImmutable $periodEnd, CarbonImmutable $today): ?Invoice
    {
        try {
            $order = DB::transaction(function () use ($subscription, $periodEnd) {
                // Lock the plan: two runs at the same moment must not make two renewal orders.
                Subscription::query()->whereKey($subscription->id)->lockForUpdate()->first();
                $existing = Order::where('renews_subscription_id', $subscription->id)
                    ->where('period_ends_on', $periodEnd->toDateString())->where('status', '!=', OrderStatus::Cancelled)->first();

                return $existing ?? Order::create([
                    'customer_id' => $subscription->customer_id,
                    'product_id' => $subscription->product_id,
                    'status' => OrderStatus::Pending,
                    'source' => OrderSource::Renewal,
                    'ordered_at' => now(),
                    'price_excl_cents' => $subscription->product->price_excl_cents,
                    'discount_cents' => 0,
                    'renews_subscription_id' => $subscription->id,
                    'period_ends_on' => $periodEnd->toDateString(),
                ]);
            });

            return $this->invoices->forOrder($order, $today);
        } catch (Throwable $e) {
            report($e);   // one customer's problem (e.g. VAT data) must not stop the round

            return null;
        }
    }

    /** Renewal invoices still unpaid: a reminder 14 days before the end, and on the last day. */
    private function remindRenewals(CarbonImmutable $today): int
    {
        $invoices = Invoice::query()
            ->where('type', InvoiceType::Invoice)->whereIn('status', self::UNPAID)
            ->whereHas('order', fn (Builder $q) => $q->whereNotNull('renews_subscription_id')
                ->whereHas('product', fn (Builder $p) => $p->whereIn('type', [ProductType::Yearly, ProductType::Team])))
            ->with('order.renewedSubscription')
            ->get();

        $made = 0;
        foreach ($invoices as $invoice) {
            $subscription = $invoice->order?->renewedSubscription;
            if ($subscription === null || $subscription->ends_on === null || ! $subscription->renews
                || $subscription->ends_on->greaterThanOrEqualTo($invoice->order->period_ends_on ?? $subscription->ends_on->addDay())) {
                continue;   // stopped, or already extended
            }
            if ($invoice->issued_on->greaterThan($today->subDays(self::FRIENDLY_REMINDER_DAYS))) {
                continue;   // the invoice mail itself went out this week: no reminder on top of it
            }
            $type = match (true) {
                $today->greaterThanOrEqualTo($subscription->ends_on) => NoticeType::Renewal0,
                $today->greaterThanOrEqualTo($subscription->ends_on->copy()->subDays(self::RENEWAL_REMINDER_DAYS)) => NoticeType::Renewal14,
                default => null,
            };
            // Past the end the overdue reminders take over; Renewal0 only on (or just after) the last day.
            if ($type === NoticeType::Renewal0 && $today->greaterThan($subscription->ends_on->copy()->addDays(3))) {
                continue;
            }
            if ($type !== null && $this->notice($type, $invoice)) {
                $made++;
            }
        }

        return $made;
    }

    /**
     * Unpaid invoices past their due date: 7 days friendly, 21 days firm. Invoices from the old
     * Excel register are left out: the old bank data is incomplete, so a reminder could go to a
     * customer who paid. Finance sees those in the weekly list instead.
     */
    private function remindOverdue(CarbonImmutable $today): int
    {
        $invoices = Invoice::query()
            ->where('type', InvoiceType::Invoice)->whereIn('status', self::UNPAID)->where('is_legacy', false)
            ->where('due_on', '<=', $today->subDays(self::FRIENDLY_REMINDER_DAYS)->toDateString())
            ->get();

        $made = 0;
        foreach ($invoices as $invoice) {
            $type = $invoice->due_on->lessThanOrEqualTo($today->subDays(self::FIRM_REMINDER_DAYS)) ? NoticeType::Overdue21 : NoticeType::Overdue7;
            if ($this->notice($type, $invoice)) {
                $made++;
            }
        }

        return $made;
    }

    /** A team that has not paid its renewal yet keeps access 14 days after the end. */
    private function startTeamGrace(CarbonImmutable $today): int
    {
        $teams = Subscription::query()
            ->where('status', SubscriptionStatus::Active)->where('renews', true)->whereNull('grace_until')
            ->whereHas('product', fn (Builder $q) => $q->where('type', ProductType::Team))
            ->where('ends_on', '<', $today->toDateString())
            ->where('ends_on', '>=', $today->subDays(self::TEAM_GRACE_DAYS)->toDateString())
            ->whereHas('renewalOrders', fn (Builder $q) => $q->whereColumn('orders.period_ends_on', '>', 'subscriptions.ends_on')
                ->whereHas('invoices', fn (Builder $i) => $i->whereIn('status', self::UNPAID)))
            ->get();

        foreach ($teams as $team) {
            $team->update(['grace_until' => CarbonImmutable::parse($team->ends_on)->addDays(self::TEAM_GRACE_DAYS)->toDateString()]);
        }

        return $teams->count();
    }

    /**
     * Past the end (and past any grace): expired. Access already stopped on that date (it is
     * checked against the dates), this makes it visible in the panel and the reports.
     */
    private function expire(CarbonImmutable $today): int
    {
        return Subscription::query()
            ->where('status', SubscriptionStatus::Active)
            ->whereNotNull('ends_on')->where('ends_on', '<', $today->toDateString())
            ->where(fn (Builder $q) => $q->whereNull('grace_until')->orWhere('grace_until', '<', $today->toDateString()))
            ->update(['status' => SubscriptionStatus::Expired]);
    }

    /** The customer stopped the plan (or it was cancelled) while a renewal invoice was open: a credit note cancels it. */
    private function creditStopped(CarbonImmutable $today): int
    {
        $orders = Order::query()
            ->whereNotNull('renews_subscription_id')
            ->whereIn('status', [OrderStatus::Pending, OrderStatus::AwaitingPayment])
            ->whereHas('renewedSubscription', fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('renews', false)->orWhere('status', SubscriptionStatus::Cancelled)))
            ->get();

        $credited = 0;
        foreach ($orders as $order) {
            try {
                $invoice = $order->invoices()->where('type', InvoiceType::Invoice)->whereIn('status', self::UNPAID)->first();
                if ($invoice !== null) {
                    $this->invoices->creditNote($invoice, $today);
                    $credited++;
                }
                $order->update(['status' => OrderStatus::Cancelled, 'cancelled_at' => now()]);
                $order->renewedSubscription?->update(['grace_until' => null]);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $credited;
    }

    /** A newer reminder replaces an unsent older one; a paid or credited invoice needs none. */
    private function dropStaleNotices(): int
    {
        $pending = BillingNotice::where('status', BillingNotice::PENDING)->with('invoice')->get();
        $dropped = 0;
        foreach ($pending as $notice) {
            $newer = BillingNotice::where('invoice_id', $notice->invoice_id)->where('id', '>', $notice->id)->exists();
            $reason = match (true) {
                ! in_array($notice->invoice->status, self::UNPAID, true) => 'invoice no longer open (paid or credited)',
                $newer => 'replaced by a newer reminder',
                default => null,
            };
            if ($reason !== null) {
                $notice->update(['status' => BillingNotice::SKIPPED, 'skip_reason' => $reason]);
                $dropped++;
            }
        }

        return $dropped;
    }

    /** @return bool true when this reminder is new */
    private function notice(NoticeType $type, Invoice $invoice): bool
    {
        return BillingNotice::firstOrCreate(['type' => $type, 'invoice_id' => $invoice->id], ['status' => BillingNotice::PENDING])->wasRecentlyCreated;
    }

    /**
     * For finance's weekly list: unpaid for 30 days or more, old register included.
     *
     * @return Collection<int, Invoice>
     */
    public function longOverdue(?CarbonImmutable $today = null): Collection
    {
        $today ??= CarbonImmutable::today();

        return Invoice::query()
            ->where('type', InvoiceType::Invoice)->whereIn('status', self::UNPAID)
            ->where('due_on', '<=', $today->subDays(self::FINANCE_LIST_DAYS)->toDateString())
            ->orderBy('due_on')
            ->get();
    }
}
