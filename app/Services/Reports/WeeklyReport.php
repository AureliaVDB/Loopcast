<?php

namespace App\Services\Reports;

use App\Enums\AutomationRunStatus;
use App\Enums\OrderStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\TicketStatus;
use App\Models\AutomationRun;
use App\Models\NewsletterDelivery;
use App\Models\Order;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Models\Ticket;
use App\Services\Automation\AutomationOverview;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The weekly KPI report (n8n workflow 9): the figures the team used to collect by hand, or never had.
 * The week is the 7 days before the report day, compared with the 7 days before that. Figures marked "now"
 * (subscriptions, open invoices, open tickets, subscribers) are always today's state.
 * Counts and amounts only: no names, addresses or invoice lines, so the mail can go to the whole team.
 * Read-only; amounts in cents.
 */
final class WeeklyReport
{
    /** The company goal: 3,000 customers without more admin staff. */
    public const CUSTOMER_GOAL = 3000;

    public function __construct(private readonly AutomationOverview $overview) {}

    /** @return array<string, mixed> */
    public function build(?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $from = $today->subDays(7);
        $to = $today->subDay();
        $before = [$today->subDays(14), $today->subDays(8)];

        $revenue = RevenueReport::period($from, $to);
        $revenueBefore = RevenueReport::period(...$before);

        return [
            'week' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'revenue' => [
                'net' => $revenue['net'],
                'net_before' => $revenueBefore['net'],
                'invoices' => $revenue['invoices'],
                'credited' => $revenue['credited'],
                'received' => $revenue['received'],
                'received_before' => $revenueBefore['received'],
            ],
            'orders' => $this->orders($from, $to) + ['paid_before' => $this->paidOrders(...$before)->count()],
            'subscriptions' => $this->subscriptions($from, $to),
            'outstanding' => RevenueReport::outstanding(),
            'support' => $this->support($from, $to),
            'newsletter' => $this->newsletter($from, $to),
            'automation' => $this->automation($from, $to),
        ];
    }

    /**
     * @param  array<string, mixed>  $report  from build()
     * @return array{subject: string, text: string}
     */
    public function mail(array $report): array
    {
        $r = $report;
        $week = CarbonImmutable::parse($r['week']['from'])->format('d/m').' – '.CarbonImmutable::parse($r['week']['to'])->format('d/m/Y');
        $products = collect($r['orders']['by_product'])->map(fn (int $n, string $type) => "{$type} {$n}")->join(', ') ?: 'none';
        $late = $r['automation']['needs_a_look'];

        $lines = [
            "LoopCasts in the week {$week}",
            '',
            'MONEY (excl. VAT)',
            '- Invoiced (net, after credit notes): '.self::eur($r['revenue']['net']).self::change($r['revenue']['net'], $r['revenue']['net_before'], true),
            "- Invoices: {$r['revenue']['invoices']}, credited: ".self::eur(-$r['revenue']['credited']),
            '- Received on invoices: '.self::eur($r['revenue']['received']).self::change($r['revenue']['received'], $r['revenue']['received_before'], true),
            "- Still to come in now: {$r['outstanding']['invoices']} invoices, ".self::eur($r['outstanding']['amount'])
                ." (overdue: {$r['outstanding']['overdue_invoices']}, ".self::eur($r['outstanding']['overdue_amount']).')',
            '',
            'ORDERS AND CUSTOMERS',
            "- Paid orders: {$r['orders']['paid']}".self::change($r['orders']['paid'], $r['orders']['paid_before'])." ({$products})",
            "- New customers: {$r['orders']['new_customers']}",
            "- Customers with an active subscription now: {$r['subscriptions']['customers']} of the goal ".number_format(self::CUSTOMER_GOAL, 0, ',', '.')
                ." ({$r['subscriptions']['goal_percent']}%)",
            "- Active subscriptions now: {$r['subscriptions']['active']}, recurring revenue ".self::eur($r['subscriptions']['per_month']).' per month',
            "- From today, next 30 days: {$r['subscriptions']['renewing_30_days']} renewals, {$r['subscriptions']['stopping_30_days']} stop (cancelled by the customer)",
            "- Ended this week: {$r['subscriptions']['ended']}",
            '',
            'SUPPORT',
            "- Tickets in: {$r['support']['received']}, closed: {$r['support']['closed']}, open now: {$r['support']['open']}",
            "- First answer late (promise: 1 working day): {$r['support']['late']}"
                .($r['support']['median_first_answer_hours'] !== null ? ", median first answer {$r['support']['median_first_answer_hours']} h" : ''),
            '',
            'NEWSLETTER',
            "- Subscribed now: {$r['newsletter']['subscribed']} (+{$r['newsletter']['new']}, -{$r['newsletter']['unsubscribed']} this week)",
            "- Mails sent: {$r['newsletter']['sent']}",
            '',
            'AUTOMATION',
            "- Failed runs this week: {$r['automation']['failures']}",
            '- Needs a look now: '.($late === [] ? 'nothing' : implode(', ', $late)),
            '',
            'Details: '.url('/admin'),
        ];

        return ['subject' => "LoopCasts week report {$week}", 'text' => implode("\n", $lines)];
    }

    /** @return array{paid: int, by_product: array<string, int>, new_customers: int} */
    private function orders(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $byProduct = $this->paidOrders($from, $to)->join('products', 'products.id', '=', 'orders.product_id')
            ->selectRaw('products.type, count(*) as n')->groupBy('products.type')->orderBy('products.type')
            ->pluck('n', 'type')->map(fn ($n) => (int) $n)->all();

        // A new customer: their first paid order falls in this week.
        $newCustomers = DB::query()->fromSub(
            Order::where('status', OrderStatus::Paid)->whereNotNull('paid_at')
                ->selectRaw('customer_id, min(paid_at) as first_paid')->groupBy('customer_id'), 'f',
        )->whereBetween('first_paid', [$from->startOfDay(), $to->endOfDay()])->count();

        return ['paid' => array_sum($byProduct), 'by_product' => $byProduct, 'new_customers' => $newCustomers];
    }

    /** @return Builder<Order> */
    private function paidOrders(CarbonImmutable $from, CarbonImmutable $to)
    {
        return Order::where('orders.status', OrderStatus::Paid)->whereBetween('orders.paid_at', [$from->startOfDay(), $to->endOfDay()]);
    }

    /** @return array<string, int> */
    private function subscriptions(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $today = CarbonImmutable::today();
        $active = Subscription::where('status', SubscriptionStatus::Active);
        $customers = (clone $active)->distinct()->count('customer_id');
        $soon = fn (bool $renews) => (clone $active)->where('renews', $renews)
            ->whereBetween('ends_on', [$today->toDateString(), $today->addDays(30)->toDateString()])->count();

        return [
            'active' => (clone $active)->count(),
            'customers' => $customers,
            'goal_percent' => (int) floor($customers * 100 / self::CUSTOMER_GOAL),
            'per_month' => RevenueReport::recurring()['per_month'],
            'renewing_30_days' => $soon(true),
            'stopping_30_days' => $soon(false),
            'ended' => Subscription::whereIn('status', [SubscriptionStatus::Expired, SubscriptionStatus::Cancelled])
                ->whereBetween('ends_on', [$from->toDateString(), $to->toDateString()])->count(),
        ];
    }

    /** @return array{received: int, closed: int, open: int, late: int, median_first_answer_hours: ?float} */
    private function support(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $week = [$from->startOfDay(), $to->endOfDay()];
        $received = Ticket::whereBetween('received_at', $week);
        $now = now();

        // Late: answered after the promise, or still unanswered while the promise has passed.
        $late = (clone $received)->where(fn ($q) => $q->whereColumn('first_responded_at', '>', 'first_response_due_at')
            ->orWhere(fn ($q) => $q->whereNull('first_responded_at')->where('first_response_due_at', '<', $now)))->count();

        $median = (clone $received)->whereNotNull('first_responded_at')
            ->selectRaw('percentile_cont(0.5) within group (order by extract(epoch from first_responded_at - received_at)) as m')
            ->value('m');

        return [
            'received' => (clone $received)->count(),
            'closed' => Ticket::whereBetween('closed_at', $week)->count(),
            'open' => Ticket::where('status', '!=', TicketStatus::Closed)->count(),
            'late' => $late,
            'median_first_answer_hours' => $median === null ? null : round((float) $median / 3600, 1),
        ];
    }

    /** @return array<string, int> */
    private function newsletter(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $week = [$from->startOfDay(), $to->endOfDay()];

        return [
            'subscribed' => Subscriber::where('status', Subscriber::SUBSCRIBED)->count(),
            'new' => Subscriber::where('status', Subscriber::SUBSCRIBED)->whereBetween('consent_at', $week)->count(),
            'unsubscribed' => Subscriber::where('status', Subscriber::UNSUBSCRIBED)->whereBetween('unsubscribed_at', $week)->count(),
            'sent' => NewsletterDelivery::where('status', NewsletterDelivery::SENT)->whereBetween('sent_at', $week)->count(),
        ];
    }

    /** @return array{failures: int, needs_a_look: list<string>} */
    private function automation(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $needsALook = [];
        foreach ($this->overview->workflows() as $workflow) {
            if (in_array($workflow['state'], [AutomationOverview::LATE, AutomationOverview::FAILING], true)) {
                $needsALook[] = "{$workflow['name']} ({$workflow['state']})";
            }
        }
        foreach ($this->overview->scheduledJobs() as $job) {
            if (in_array($job['state'], [AutomationOverview::LATE, AutomationOverview::FAILING], true)) {
                $needsALook[] = "{$job['name']} ({$job['state']})";
            }
        }

        return [
            'failures' => AutomationRun::where('status', AutomationRunStatus::Error)
                ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])->count(),
            'needs_a_look' => $needsALook,
        ];
    }

    private static function eur(int $cents): string
    {
        return '€ '.number_format($cents / 100, 2, ',', '.');
    }

    /** " (+12% on the week before)": nothing when there is nothing to compare with. */
    private static function change(int $now, int $before, bool $money = false): string
    {
        if ($before === 0) {
            return '';
        }
        $percent = (int) round(($now - $before) * 100 / abs($before));
        $was = $money ? self::eur($before) : (string) $before;

        return ' ('.($percent >= 0 ? '+' : '')."{$percent}% on the week before: {$was})";
    }
}
