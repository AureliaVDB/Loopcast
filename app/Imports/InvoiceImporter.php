<?php

namespace App\Imports;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\PaymentMatchStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\VatScheme;
use App\Imports\Support\ImportReport;
use App\Imports\Support\Normalise;
use App\Imports\Support\SheetReader;
use App\Imports\Support\Tally;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceSequence;
use App\Models\Order;
use App\Models\Product;
use App\Models\Subscription;
use App\Support\Countries;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Facturen 2026.xlsx -> invoices.
 *
 *  - sheet "2026": the numbered invoices 2026-NNNN, linked to the order that carried the same number
 *  - sheet "monthly": M26-MM-NNN, linked to the customer's monthly subscription by e-mail
 *  - fill colour = payment status (green paid, orange paid a wrong amount, none open)
 *  - duplicates (0029, 0071) are kept as issued and marked legacy; gaps are listed for the accountant
 *  - afterwards the number counters continue after the highest legacy number, so new invoices never collide
 */
final class InvoiceImporter
{
    public const REGISTER = 'ADMIN (new)/Facturen 2026.xlsx';

    private const PAID = '92D050';

    private const WRONG_AMOUNT = 'FFC000';

    private const PAYMENT_TERM_DAYS = 30;

    /** @var array<string, list<int>> series => sequences seen */
    private array $numbers = [];

    public function __construct(private ImportReport $report, private CarbonImmutable $snapshot) {}

    public function run(string $dir): void
    {
        $path = $dir.'/'.self::REGISTER;
        $creditLinks = [];

        foreach (SheetReader::rows($path, '2026') as $row) {
            $link = $this->importNumbered($row);

            if ($link !== null) {
                $creditLinks[] = $link;
            }
        }

        $this->linkCreditNotes($creditLinks);

        foreach (SheetReader::rows($path, 'monthly') as $row) {
            $this->importMonthly($row);
        }

        $this->checkNumbering();
        $this->monthlyPaidUntil();
    }

    /**
     * @param  array{row: int, values: array<string, mixed>, fill: ?string, comments: array<string, string>}  $row
     * @return array{0: string, 1: string, 2: string}|null [credit note legacy_ref, credited number, ref] when this row is a credit note
     */
    private function importNumbered(array $row): ?array
    {
        $v = $row['values'];
        $ref = "invoices row {$row['row']}";
        $number = (string) Normalise::text($v['invoice_nr'] ?? null);

        if (! preg_match('/^(\d{4})-(\d{4})$/', $number, $m)) {
            $this->report->note(ImportReport::SKIPPED, 'invoice number unreadable', $ref, "\"{$number}\"");

            return null;
        }

        $ref = "{$ref} ({$number})";
        $issued = $this->date($v['date'] ?? null, $ref);
        $remark = Normalise::text($v['remark'] ?? null);
        [$excl, $vat, $total] = $this->amounts($v['amount_excl'] ?? null, $v['vat'] ?? null, $v['total'] ?? null, $ref);

        if ($issued === null || $excl === null) {
            $this->report->note(ImportReport::SKIPPED, 'invoice without a readable date or amount', $ref);

            return null;
        }

        $order = $this->order($number, (string) Normalise::text($v['customer'] ?? null));
        $customer = $order !== null ? $order->customer : $this->customerByName((string) Normalise::text($v['customer'] ?? null));

        if ($customer === null) {
            $this->report->note(ImportReport::SKIPPED, 'invoice for a customer that cannot be found', $ref, (string) Normalise::text($v['customer'] ?? null));

            return null;
        }

        $credits = preg_match('/credit note for (\d{4}-\d{4})/i', (string) $remark, $c) ? $c[1] : null;
        $isCredit = $total < 0 || $credits !== null;
        $scheme = $this->vatScheme($vat, $customer, $remark, $ref);

        $invoice = Invoice::updateOrCreate(['legacy_ref' => "facturen-2026:row-{$row['row']}"], [
            'type' => $isCredit ? InvoiceType::CreditNote : InvoiceType::Invoice,
            'series' => $m[1],
            'sequence' => (int) $m[2],
            'number' => $number,
            'customer_id' => $customer->id,
            'order_id' => $order?->id,
            'issued_on' => $issued,
            'due_on' => $issued->addDays(self::PAYMENT_TERM_DAYS),
            'status' => $this->keepDecidedStatus("facturen-2026:row-{$row['row']}", $this->status($row['fill'], $isCredit)),
            'vat_scheme' => $scheme,
            'vat_rate' => $excl === 0 ? 0 : round(abs($vat) / abs($excl) * 100),
            'amount_excl_cents' => $excl,
            'vat_cents' => $vat,
            'total_cents' => $total,
            'is_legacy' => true,
            ...$this->billing($customer),
        ]);
        Tally::record($this->report, 'invoices', $invoice);
        $this->numbers[$m[1]][] = (int) $m[2];

        if ($remark !== null && ! preg_match('/^VAT reverse charged$/i', $remark) && $credits === null) {
            $this->report->note(ImportReport::REVIEW, 'remark on invoice', $ref, $remark);
        }

        if ($order !== null && $order->vat_scheme === null && ! $isCredit) {
            $order->update(['vat_scheme' => $scheme, 'vat_rate' => $invoice->vat_rate, 'vat_cents' => $vat, 'total_cents' => $total]);
        }

        return $isCredit ? ["facturen-2026:row-{$row['row']}", (string) $credits, $ref] : null;
    }

    /** @param list<array{0: string, 1: string, 2: string}> $links */
    private function linkCreditNotes(array $links): void
    {
        foreach ($links as [$legacyRef, $creditedNumber, $ref]) {
            $credited = Invoice::where('number', $creditedNumber)->where('type', InvoiceType::Invoice)->first();

            if ($credited === null) {
                $this->report->note(ImportReport::REVIEW, 'credit note without the invoice it corrects', $ref, $creditedNumber ?: 'no invoice number in the remark');

                continue;
            }

            Invoice::where('legacy_ref', $legacyRef)->update(['credits_invoice_id' => $credited->id]);
            $credited->update(['status' => InvoiceStatus::Credited]);
        }
    }

    /** @param array{row: int, values: array<string, mixed>, fill: ?string, comments: array<string, string>} $row */
    private function importMonthly(array $row): void
    {
        $v = $row['values'];
        $number = (string) Normalise::text($v['invoice_nr'] ?? null);
        $ref = "monthly row {$row['row']} ({$number})";

        if (! preg_match('/^(M\d{2}-\d{2})-(\d{3})$/', $number, $m)) {
            $this->report->note(ImportReport::SKIPPED, 'monthly invoice number unreadable', $ref, "\"{$number}\"");

            return;
        }

        $email = Normalise::email($v['email'] ?? null);
        $issued = $this->date($v['date'] ?? null, $ref);
        [$excl, $vat, $total] = $this->amounts($v['amount_excl'] ?? null, $v['vat'] ?? null, $v['total'] ?? null, $ref);

        if ($email === null || $issued === null || $excl === null) {
            $this->report->note(ImportReport::SKIPPED, 'monthly invoice without a readable e-mail, date or amount', $ref);

            return;
        }

        $customer = Customer::firstOrCreate(['email' => $email], ['name' => Normalise::text($v['customer'] ?? null)]);

        if ($customer->wasRecentlyCreated) {
            $this->report->note(ImportReport::REVIEW, 'monthly invoice for someone without a login or order', $ref, $email);
        } elseif ($customer->name === null && Normalise::text($v['customer'] ?? null) !== null) {
            // logins had no name; the monthly sheet has it
            $customer->update(['name' => Normalise::text($v['customer'])]);

            if ($customer->user !== null && $customer->user->name === null) {
                $customer->user->update(['name' => $customer->name]);
            }
        }

        $subscription = Subscription::where('customer_id', $customer->id)
            ->where('product_id', Product::where('code', 'monthly')->value('id'))
            ->where('starts_on', '<=', $issued->addDays(31))
            ->latest('starts_on')->first();

        $invoice = Invoice::updateOrCreate(['legacy_ref' => "facturen-monthly:{$number}"], [
            'type' => InvoiceType::Invoice,
            'series' => $m[1],
            'sequence' => (int) $m[2],
            'number' => $number,
            'customer_id' => $customer->id,
            'subscription_id' => $subscription?->id,
            'issued_on' => $issued,
            'due_on' => $issued->addDays(self::PAYMENT_TERM_DAYS),
            'status' => $this->keepDecidedStatus("facturen-monthly:{$number}", $this->status($row['fill'], false)),
            'vat_scheme' => $this->vatScheme($vat, $customer, null, $ref),
            'vat_rate' => $excl === 0 ? 0 : round($vat / $excl * 100),
            'amount_excl_cents' => $excl,
            'vat_cents' => $vat,
            'total_cents' => $total,
            'is_legacy' => true,
            ...$this->billing($customer),
        ]);
        Tally::record($this->report, 'monthly invoices', $invoice);
        $this->numbers[$m[1]][] = (int) $m[2];

        if ($subscription === null) {
            $this->report->note(ImportReport::REVIEW, 'monthly invoice without a monthly subscription', $ref, $email);
        }
    }

    private function date(mixed $raw, string $ref): ?CarbonImmutable
    {
        [$date, $note] = Normalise::date($raw, 2026, $this->snapshot);

        if ($note !== null) {
            $this->report->note($date === null ? ImportReport::SKIPPED : ImportReport::FIXED, 'invoice date format', $ref, $note);
        }

        return $date;
    }

    /** @return array{0: ?int, 1: int, 2: int} excl, VAT and total in cents; the total is recomputed when the sheet adds up wrong */
    private function amounts(mixed $excl, mixed $vat, mixed $total, string $ref): array
    {
        $e = Normalise::cents($excl);
        $v = Normalise::cents($vat) ?? 0;
        $t = Normalise::cents($total);

        if ($e === null) {
            return [null, 0, 0];
        }

        if ($t !== $e + $v) {
            $this->report->note(ImportReport::FIXED, 'total does not add up, recomputed', $ref, sprintf('sheet %s, excl + VAT = %s', $t === null ? 'empty' : number_format($t / 100, 2, ',', '.'), number_format(($e + $v) / 100, 2, ',', '.')));
        }

        return [$e, $v, $e + $v];
    }

    private function status(?string $fill, bool $isCredit): InvoiceStatus
    {
        return match (true) {
            $isCredit => InvoiceStatus::Paid,   // a credit note settles (part of) another invoice
            $fill === self::PAID => InvoiceStatus::Paid,
            $fill === self::WRONG_AMOUNT => InvoiceStatus::PartiallyPaid,
            default => InvoiceStatus::Open,
        };
    }

    /**
     * The colour in the register is the status on import. A status decided after that (paid by a
     * matched bank payment, credited by a credit note) is kept when the register is imported again.
     */
    private function keepDecidedStatus(string $legacyRef, InvoiceStatus $fromColour): InvoiceStatus
    {
        $existing = Invoice::where('legacy_ref', $legacyRef)->first();

        if ($existing === null) {
            return $fromColour;
        }

        if ($existing->status === InvoiceStatus::Credited) {
            return InvoiceStatus::Credited;
        }

        $settledByBank = $existing->payments()->whereIn('match_status', [PaymentMatchStatus::Matched, PaymentMatchStatus::Confirmed])->exists();

        return $settledByBank ? $existing->status : $fromColour;
    }

    /** Which VAT rule the invoice applied, judged from the amounts and the customer. */
    private function vatScheme(int $vat, Customer $customer, ?string $remark, string $ref): VatScheme
    {
        $country = $customer->country_code;

        if ($vat !== 0) {
            if ($country !== null && ! Countries::isEu($country)) {
                $this->report->note(ImportReport::REVIEW, 'VAT charged to a customer outside the EU', $ref, (string) $country);
            }

            return $country === null || $country === 'BE' || ! Countries::isEu($country) ? VatScheme::Domestic : VatScheme::EuPrivate;
        }

        if ($remark !== null && str_contains(mb_strtolower($remark), 'reverse charge')) {
            return VatScheme::ReverseCharge;
        }

        if ($country !== null && ! Countries::isEu($country)) {
            return VatScheme::Export;
        }

        if ($country !== 'BE' && $customer->vat_number !== null) {
            return VatScheme::ReverseCharge;
        }

        $topic = match (true) {
            $country === null => 'no VAT charged, customer country unknown',
            $country === 'BE' => 'no VAT charged to a Belgian customer (should be 21%)',
            default => 'no VAT charged to an EU customer without a VAT number (should be 21%)',
        };
        $this->report->note(ImportReport::REVIEW, $topic, $ref, $customer->company ?? $customer->email);

        return $customer->vat_number !== null ? VatScheme::ReverseCharge : VatScheme::Export;
    }

    /** The order that carried this invoice number; when two did (0071), the one whose name matches. */
    private function order(string $number, string $customerName): ?Order
    {
        /** @var Collection<int, Order> $orders */
        $orders = Order::with('customer')->where('legacy_invoice_number', $number)->get();
        $wanted = Normalise::name($customerName);

        return $orders->first(fn (Order $o) => in_array($wanted, [Normalise::name($o->customer->name), Normalise::name($o->customer->company)], true))
            ?? $orders->first();
    }

    private function customerByName(string $name): ?Customer
    {
        if ($name === '') {
            return null;
        }

        $matches = Customer::whereRaw('lower(name) = ?', [mb_strtolower($name)])->orWhereRaw('lower(company) = ?', [mb_strtolower($name)])->limit(2)->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    /** @return array<string, ?string> */
    private function billing(Customer $customer): array
    {
        return [
            'billing_name' => $customer->name,
            'billing_company' => $customer->company,
            'billing_vat_number' => $customer->vat_number,
            'billing_country' => $customer->country_code,
            'po_number' => $customer->po_number,
        ];
    }

    /** Gaps and duplicates per series, then move the counters past the legacy numbers. */
    private function checkNumbering(): void
    {
        foreach ($this->numbers as $series => $sequences) {
            $counts = array_count_values($sequences);

            foreach (array_filter($counts, fn ($n) => $n > 1) as $sequence => $n) {
                $this->report->note(ImportReport::REVIEW, 'invoice number used more than once', $this->format($series, $sequence), "{$n} invoices");
            }

            foreach (array_diff(range(1, max($sequences)), $sequences) as $missing) {
                $this->report->note(ImportReport::REVIEW, 'invoice number missing (gap in the numbering)', $this->format($series, $missing));
            }

            $counter = InvoiceSequence::firstOrNew(['series' => $series]);

            if ($counter->last_number < max($sequences)) {
                $counter->last_number = max($sequences);
                $counter->save();
            }
        }
    }

    private function format(string $series, int $sequence): string
    {
        return str_starts_with($series, 'M') ? sprintf('%s-%03d', $series, $sequence) : sprintf('%s-%04d', $series, $sequence);
    }

    /**
     * Monthly subscriptions had no end date in the old site. Paid-until = one month after the
     * last paid monthly invoice. Someone whose latest invoices are unpaid stopped paying unnoticed.
     */
    private function monthlyPaidUntil(): void
    {
        $monthly = Product::where('code', 'monthly')->value('id');

        Subscription::where('product_id', $monthly)->whereNull('ends_on')->with('customer')->get()
            ->each(function (Subscription $subscription) {
                $invoices = Invoice::where('subscription_id', $subscription->id)->orderBy('issued_on')->get();

                if ($invoices->isEmpty()) {
                    return;
                }

                // Paid until the first month that is unpaid and overdue. An unpaid invoice that is not
                // due yet (the June run in a June export) is still in good standing.
                $overdue = $invoices->filter(fn (Invoice $i) => $i->status !== InvoiceStatus::Paid && $i->due_on->lt($this->snapshot));
                $last = $overdue->isNotEmpty()
                    ? $invoices->filter(fn (Invoice $i) => $i->issued_on->lt($overdue->first()->issued_on))->last()
                    : $invoices->last();
                $paidUntil = $last?->issued_on->addMonthNoOverflow() ?? $subscription->starts_on;
                $status = $subscription->status;

                if ($overdue->isNotEmpty()) {
                    $this->report->note(ImportReport::REVIEW, 'monthly subscriber has overdue invoices', $subscription->customer->email, "paid until {$paidUntil->toDateString()}, {$overdue->count()} overdue: ".$overdue->pluck('number')->implode(', '));
                }

                if ($paidUntil->lt($this->snapshot) && $status === SubscriptionStatus::Active) {
                    $this->report->note(ImportReport::REVIEW, 'monthly subscriber stopped paying -> expired', $subscription->customer->email, "paid until {$paidUntil->toDateString()}");
                    $status = SubscriptionStatus::Expired;
                }

                $subscription->update(['ends_on' => $paidUntil, 'status' => $status]);
                $this->report->count('monthly subscriptions: paid-until date set');
            });
    }
}
