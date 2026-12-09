<?php

namespace App\Services\Reports;

use App\Enums\BillingPeriod;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\PaymentMatchStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\VatScheme;
use App\Support\Quarter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Revenue for one quarter, from the invoices themselves: one query instead of summing green rows by hand,
 * so two people always get the same total. Revenue counts by invoice date; a credit note (negative amounts)
 * takes its invoice back out. Old-register invoices count too: they are what the accountant has.
 * Read-only; amounts in cents.
 */
final class RevenueReport
{
    public function __construct(private readonly Quarter $quarter) {}

    /**
     * One row per month, plus the quarter total.
     *
     * @return array<string, array{invoices: int, invoiced: int, credited: int, net: int, vat: int, total: int, received: int}>
     */
    public function months(): array
    {
        $rows = [];
        foreach ($this->quarter->months() as $month) {
            $rows[$month->format('F Y')] = self::period($month, $month->endOfMonth()->startOfDay());
        }
        $rows['Total '.$this->quarter->label()] = self::period($this->quarter->start(), $this->quarter->end());

        return $rows;
    }

    /**
     * Per VAT rule, the split the VAT return needs.
     *
     * @return array<string, array{invoices: int, net: int, vat: int}>
     */
    public function byVatRule(): array
    {
        $sums = self::invoices($this->quarter->start(), $this->quarter->end())
            ->selectRaw('vat_scheme, count(*) as n, sum(amount_excl_cents) as net, sum(vat_cents) as vat')
            ->groupBy('vat_scheme')->get()->keyBy('vat_scheme');

        $rows = [];
        foreach (VatScheme::cases() as $scheme) {
            $row = $sums->get($scheme->value);
            $rows[$scheme->getLabel()] = [
                'invoices' => (int) ($row->n ?? 0),
                'net' => (int) ($row->net ?? 0),
                'vat' => (int) ($row->vat ?? 0),
            ];
        }

        return $rows;
    }

    /**
     * Money still to come in today, whatever the quarter: open invoices, and the rest of those paid with the wrong amount.
     *
     * @return array{invoices: int, amount: int, overdue_invoices: int, overdue_amount: int}
     */
    public static function outstanding(): array
    {
        $paid = DB::table('payments')->selectRaw('invoice_id, sum(amount_cents) as paid')
            ->whereIn('match_status', [PaymentMatchStatus::Matched->value, PaymentMatchStatus::Confirmed->value])
            ->whereNotNull('invoice_id')->groupBy('invoice_id');

        $open = fn () => DB::table('invoices')
            ->leftJoinSub($paid, 'p', 'p.invoice_id', '=', 'invoices.id')
            ->whereIn('status', [InvoiceStatus::Open->value, InvoiceStatus::PartiallyPaid->value]);
        $rest = 'sum(case when status = \'partially_paid\' then greatest(total_cents - coalesce(p.paid, 0), 0) else total_cents end)';

        $all = $open()->selectRaw("count(*) as n, {$rest} as amount")->first();
        $overdue = $open()->where('due_on', '<', today())->selectRaw("count(*) as n, {$rest} as amount")->first();

        return [
            'invoices' => (int) ($all->n ?? 0),
            'amount' => (int) ($all->amount ?? 0),
            'overdue_invoices' => (int) ($overdue->n ?? 0),
            'overdue_amount' => (int) ($overdue->amount ?? 0),
        ];
    }

    /**
     * Recurring revenue per month (excl. VAT) of the subscriptions active today: monthly price, or yearly price / 12.
     *
     * @return array{subscriptions: int, per_month: int}
     */
    public static function recurring(): array
    {
        $row = DB::table('subscriptions')->join('products', 'products.id', '=', 'subscriptions.product_id')
            ->where('subscriptions.status', SubscriptionStatus::Active->value)
            ->whereIn('products.billing_period', [BillingPeriod::Month->value, BillingPeriod::Year->value])
            ->selectRaw("count(*) as n, sum(case when products.billing_period = 'month' then products.price_excl_cents else products.price_excl_cents / 12.0 end) as per_month")
            ->first();

        return ['subscriptions' => (int) ($row->n ?? 0), 'per_month' => (int) round((float) ($row->per_month ?? 0))];
    }

    /**
     * Numbers used twice, and numbers skipped, between the lowest and highest number of each series in this quarter.
     * The range is checked against the whole series: the old register sometimes dated a number in the next month,
     * which is not a gap. The platform never has either problem; the old register does.
     *
     * @return array{duplicates: list<string>, missing: list<string>}
     */
    public function numberChecks(): array
    {
        $ranges = self::invoices($this->quarter->start(), $this->quarter->end())->whereNotNull('sequence')
            ->selectRaw('series, min(sequence) as low, max(sequence) as high')->groupBy('series')->orderBy('series')->get();

        $duplicates = [];
        $missing = [];
        foreach ($ranges as $range) {
            $series = (string) $range->series;
            $invoices = DB::table('invoices')->where('series', $series)->whereBetween('sequence', [$range->low, $range->high])
                ->orderBy('sequence')->get(['sequence', 'number']);
            $counts = $invoices->countBy('sequence');
            foreach ($counts as $sequence => $count) {
                if ($count > 1) {
                    $duplicates[] = (string) $invoices->firstWhere('sequence', $sequence)?->number;
                }
            }

            $width = strlen((string) $invoices->first()->number) - strlen((string) $series) - 1;
            $have = $counts->keys()->map(fn ($s) => (int) $s)->all();
            for ($s = min($have); $s <= max($have); $s++) {
                if (! in_array($s, $have, true)) {
                    $missing[] = $series.'-'.str_pad((string) $s, max($width, 1), '0', STR_PAD_LEFT);
                }
            }
        }

        return ['duplicates' => $duplicates, 'missing' => $missing];
    }

    /**
     * Any period, also outside a quarter (the weekly report uses it for one week).
     *
     * @return array{invoices: int, invoiced: int, credited: int, net: int, vat: int, total: int, received: int}
     */
    public static function period(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $row = self::invoices($from, $to)->selectRaw(
            'count(*) filter (where type = ?) as n,
             coalesce(sum(amount_excl_cents) filter (where type = ?), 0) as invoiced,
             coalesce(sum(amount_excl_cents) filter (where type = ?), 0) as credited,
             coalesce(sum(amount_excl_cents), 0) as net, coalesce(sum(vat_cents), 0) as vat, coalesce(sum(total_cents), 0) as total',
            [InvoiceType::Invoice->value, InvoiceType::Invoice->value, InvoiceType::CreditNote->value],
        )->first();

        $received = DB::table('payments')
            ->whereBetween('booked_on', [$from->toDateString(), $to->toDateString()])
            ->whereNotNull('invoice_id')->where('amount_cents', '>', 0)
            ->whereIn('match_status', [PaymentMatchStatus::Matched->value, PaymentMatchStatus::Confirmed->value])
            ->sum('amount_cents');

        return [
            'invoices' => (int) $row->n,
            'invoiced' => (int) $row->invoiced,
            'credited' => (int) $row->credited,
            'net' => (int) $row->net,
            'vat' => (int) $row->vat,
            'total' => (int) $row->total,
            'received' => (int) $received,
        ];
    }

    private static function invoices(CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return DB::table('invoices')->whereBetween('issued_on', [$from->toDateString(), $to->toDateString()]);
    }
}
