<?php

namespace App\Services\Reports;

use App\Enums\AutomationEventStatus;
use App\Enums\AutomationRunStatus;
use App\Enums\OrderSource;
use App\Enums\PaymentMatchStatus;
use App\Enums\PaymentSource;
use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Services\Access\Access;
use App\Services\Simulation\CustomerSimulator;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The figures for the evaluation (docs/evaluation.md), straight from the database.
 * Counts, shares and durations only: never a name, an address, an amount per customer or a mail text.
 * The old register (imported) and the platform's own records are reported apart, so before and after can be compared.
 * Read-only.
 */
class EvaluationReport
{
    /** @var array<string, string> payment groups: label => SQL condition */
    private const PAYMENT_GROUPS = [
        'old bank export (imported)' => 'bank_statement_id is null and source = \'kbc_csv\'',
        'uploaded bank statements' => 'bank_statement_id is not null',
        'online payments' => 'source in (\'mollie\', \'fake\')',
    ];

    public function __construct(private readonly ?CarbonInterface $since = null) {}

    /** @return array<string, array<string, int|float|string>> section => [figure => value] */
    public function sections(): array
    {
        return [
            'Orders' => $this->orders(),
            'Invoice numbers' => $this->invoiceNumbers(),
            'Payments: old bank export (imported)' => $this->payments(self::PAYMENT_GROUPS['old bank export (imported)']),
            'Payments: uploaded bank statements' => $this->payments(self::PAYMENT_GROUPS['uploaded bank statements']),
            'Payments: online' => $this->payments(self::PAYMENT_GROUPS['online payments']),
            'Waiting for access after a bank transfer' => $this->accessAfterTransfer(),
            'Renewals and expiry' => $this->renewals(),
            'Support: old mailbox (imported)' => $this->tickets(legacy: true),
            'Support: platform tickets' => $this->tickets(legacy: false),
            'Support: simulated customers (demo:simulate)' => $this->tickets(legacy: false, simulated: true),
            'Automation (n8n)' => $this->automation(),
        ];
    }

    /** @return array<string, int> */
    private function orders(): array
    {
        $orders = fn () => $this->since(DB::table('orders')->where('source', '!=', OrderSource::LegacyImport->value), 'created_at');

        $figures = [];
        foreach (OrderSource::cases() as $source) {
            if ($source !== OrderSource::LegacyImport) {
                $figures["orders: {$source->value}"] = $orders()->where('source', $source->value)->count();
            }
        }
        // The totals are real orders only: simulated ones are counted on their own line above.
        $real = fn () => $orders()->where('source', '!=', OrderSource::Simulation->value);
        $figures['paid'] = $real()->whereNotNull('paid_at')->count();
        $figures['waiting for payment'] = $real()->whereNull('paid_at')->whereNull('cancelled_at')->count();

        return $figures;
    }

    /**
     * Duplicates and gaps per numbering series, for the old register and for the platform.
     *
     * @return array<string, int>
     */
    private function invoiceNumbers(): array
    {
        $figures = [];
        foreach (['old register' => true, 'platform' => false] as $label => $legacy) {
            $series = DB::table('invoices')->where('is_legacy', $legacy)->whereNotNull('sequence')
                ->selectRaw('series, count(*) as n, count(distinct sequence) as distinct_n, min(sequence) as low, max(sequence) as high')
                ->groupBy('series')->get();

            $figures["{$label}: invoices"] = (int) $series->sum('n');
            $figures["{$label}: numbers used twice"] = (int) $series->sum(fn ($s) => $s->n - $s->distinct_n);
            $figures["{$label}: numbers missing"] = (int) $series->sum(fn ($s) => ($s->high - $s->low + 1) - $s->distinct_n);
        }

        return $figures;
    }

    /** @return array<string, int|string> */
    private function payments(string $group): array
    {
        $payments = fn () => $this->since(DB::table('payments')->whereRaw($group), 'created_at');

        $total = $payments()->count();
        $figures = ['payments' => $total];
        foreach (PaymentMatchStatus::cases() as $status) {
            $figures[$status->value] = $payments()->where('match_status', $status->value)->count();
        }
        $figures['matched without a person'] = $this->share($figures[PaymentMatchStatus::Matched->value], $total);
        $figures['needed a person (suggested, confirmed, unmatched)'] = $this->share(
            $figures[PaymentMatchStatus::Suggested->value] + $figures[PaymentMatchStatus::Confirmed->value] + $figures[PaymentMatchStatus::Unmatched->value],
            $total,
        );

        return $figures;
    }

    /**
     * From the day the money was on the account to the moment the order was paid (and access started).
     *
     * @return array<string, int|string>
     */
    private function accessAfterTransfer(): array
    {
        $days = $this->since(DB::table('payments'), 'payments.created_at')
            ->join('invoices', 'invoices.id', '=', 'payments.invoice_id')
            ->join('orders', 'orders.id', '=', 'invoices.order_id')
            ->where('payments.source', PaymentSource::KbcCsv->value)
            ->whereNotNull('payments.bank_statement_id')
            ->whereIn('payments.match_status', [PaymentMatchStatus::Matched->value, PaymentMatchStatus::Confirmed->value])
            ->whereNotNull('orders.paid_at')
            ->selectRaw('count(*) as n')
            ->selectRaw('percentile_cont(0.5) within group (order by (orders.paid_at::date - payments.booked_on)) as median_days')
            ->selectRaw('max(orders.paid_at::date - payments.booked_on) as max_days')
            ->first();

        return [
            'orders completed by a bank payment' => (int) $days->n,
            'days from booking to access: median' => $days->n ? round((float) $days->median_days, 1) : '–',
            'days from booking to access: longest' => $days->n ? (int) $days->max_days : '–',
        ];
    }

    /** @return array<string, int> */
    private function renewals(): array
    {
        $today = today()->toDateString();
        $figures = [];

        $notices = DB::table('billing_notices')->where('status', 'sent');
        foreach ($this->since($notices, 'sent_at')->selectRaw('type, count(*) as n')->groupBy('type')->orderBy('type')->pluck('n', 'type') as $type => $n) {
            $figures["mails sent: {$type}"] = (int) $n;
        }
        $figures['mails waiting to be sent'] = DB::table('billing_notices')->where('status', 'pending')->count();

        $figures['plans with access today'] = Access::valid(Subscription::query())->count();
        $figures['plans marked expired'] = Subscription::where('status', SubscriptionStatus::Expired)->count();
        $figures['status active, but past the end date and grace (no access)'] = Subscription::where('status', SubscriptionStatus::Active)
            ->whereNotNull('ends_on')->where('ends_on', '<', $today)
            ->where(fn ($q) => $q->whereNull('grace_until')->orWhere('grace_until', '<', $today))
            ->count();
        $figures['open invoices 30+ days overdue'] = DB::table('invoices')->whereIn('status', ['open', 'partially_paid'])
            ->where('due_on', '<', today()->subDays(30)->toDateString())->count();

        return $figures;
    }

    /** @return array<string, int|string> */
    private function tickets(bool $legacy, bool $simulated = false): array
    {
        // Mail from demo:simulate carries a Message-ID on the simulator's domain.
        $fromSimulator = fn ($q) => $q->select(DB::raw(1))->from('ticket_messages')->whereColumn('ticket_messages.ticket_id', 'tickets.id')
            ->where('ticket_messages.message_id', 'like', '%@'.CustomerSimulator::SIMULATED_MAIL_DOMAIN);
        $tickets = fn () => $this->since(
            DB::table('tickets')->where(fn ($q) => $legacy ? $q->whereNotNull('legacy_ref') : $q->whereNull('legacy_ref'))
                ->when(! $legacy, fn ($q) => $simulated ? $q->whereExists($fromSimulator) : $q->whereNotExists($fromSimulator)),
            'received_at',
        );

        $total = $tickets()->count();
        $answered = $tickets()->whereNotNull('first_responded_at');
        $inTime = $tickets()->whereNotNull('first_responded_at')->whereColumn('first_responded_at', '<=', 'first_response_due_at')->count();
        $hours = $tickets()->whereNotNull('first_responded_at')
            ->selectRaw('percentile_cont(0.5) within group (order by extract(epoch from first_responded_at - received_at) / 3600) as median_hours')
            ->value('median_hours');

        $figures = [
            'mails (tickets)' => $total,
            'answered' => $answered->count(),
            'answered within 1 working day' => $inTime,
            'first answer, median hours' => $hours === null ? '–' : round((float) $hours, 1),
            'not answered, past the deadline' => $tickets()->whereNull('first_responded_at')->whereNull('closed_at')
                ->where('first_response_due_at', '<', now())->count(),
            'flagged as an attack' => $tickets()->whereNotNull('risk_flags')->whereRaw("risk_flags::text not in ('null', '[]')")->count(),
        ];
        if (! $legacy) {
            foreach ($tickets()->selectRaw('category_source, count(*) as n')->groupBy('category_source')->orderBy('category_source')->pluck('n', 'category_source') as $source => $n) {
                $figures["sorted by: {$source}"] = (int) $n;
            }
            $figures['with a draft answer'] = $tickets()->whereNotNull('draft_source')->count();
        }

        return $figures;
    }

    /** @return array<string, int> */
    private function automation(): array
    {
        $figures = [];
        $runs = $this->since(DB::table('automation_runs'), 'created_at')
            ->selectRaw('workflow, status, count(*) as n')->groupBy('workflow', 'status')->orderBy('workflow')->orderBy('status')->get();
        foreach ($runs as $run) {
            $figures["runs: {$run->workflow} ({$run->status})"] = (int) $run->n;
        }
        $figures['failed runs reported by workflow 8'] = $this->since(DB::table('automation_runs'), 'created_at')
            ->where('status', AutomationRunStatus::Error->value)->count();

        foreach (AutomationEventStatus::cases() as $status) {
            $figures["events to n8n: {$status->value}"] = $this->since(DB::table('automation_events'), 'created_at')
                ->where('status', $status->value)->count();
        }

        return $figures;
    }

    private function since(Builder $query, string $column): Builder
    {
        return $this->since ? $query->where($column, '>=', $this->since) : $query;
    }

    private function share(int $part, int $total): string
    {
        return $total === 0 ? '–' : $part.' ('.round(100 * $part / $total).'%)';
    }
}
