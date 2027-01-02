<?php

namespace App\Services\Payments;

use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMatchStatus;
use App\Imports\Support\Normalise;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Orders\FulfilOrder;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Links an incoming payment to the invoice it pays. Rules, strongest first:
 *
 *  1. Belgian structured reference (+++123/4567/89012+++) -> matched when the amount is right
 *  2. an invoice number in the free message ("factuur 2026-0149", "Inv. 0190", "M26-03-017")
 *     -> matched when the amount is right, otherwise suggested
 *  3. same amount + same name as an open invoice -> suggested only
 *  4. same amount + same name as an old invoice the old register already marked paid (green)
 *     -> matched: two separate sources (the register and the bank) agree, so nobody has to
 *     click through a thousand old payments. Only for invoices from the old register.
 *
 * "matched" is automatic and marks the invoice paid. "suggested" waits for a person to confirm
 * (human-in-the-loop): a name and an amount are not proof. Nothing here changes a payment
 * that a person already confirmed or ignored.
 *
 * Paid twice: a customer sometimes pays an invoice that is already paid (by another bank
 * transfer, or online with Stripe). Such a payment is never linked without a person, and
 * confirm() refuses it: finance refunds it, links it to another invoice or ignores it. When a
 * platform invoice gets paid, the other suggestions for it are checked again, so none of them
 * waits to be confirmed as a second payment. Old invoices from the register keep the import's
 * rules, so the history figures stay the same.
 *
 * An invoice that becomes fully paid completes its order (FulfilOrder): access starts, or a
 * renewal extends the plan, and the customer gets the confirmation. Before, customers waited
 * up to a week for the Friday payment check. Orders from the old Excel sheet are left alone,
 * and the legacy imports build the matcher without FulfilOrder (a dry run must send nothing).
 */
final class PaymentMatcher
{
    /** @param  FulfilOrder|null  $fulfil  null: match only, complete nothing (the legacy imports) */
    public function __construct(private readonly ?FulfilOrder $fulfil) {}

    public const METHOD_REFERENCE = 'structured_reference';

    public const METHOD_INVOICE_NUMBER = 'invoice_number';

    public const METHOD_AMOUNT_NAME = 'amount_name';

    public const METHOD_REGISTER_PAID = 'register_paid';

    public function match(Payment $payment): Payment
    {
        if (in_array($payment->match_status, [PaymentMatchStatus::Confirmed, PaymentMatchStatus::Ignored, PaymentMatchStatus::Matched], true)) {
            return $payment;
        }

        if ($payment->amount_cents <= 0) {
            return $payment;
        }

        [$invoice, $method, $exact] = $this->byStructuredReference($payment)
            ?? $this->byInvoiceNumber($payment)
            ?? $this->byAmountAndName($payment)
            ?? [null, null, false];

        if ($invoice === null) {
            $payment->fill(['invoice_id' => null, 'match_status' => PaymentMatchStatus::Unmatched, 'match_method' => null, 'match_confidence' => null])->save();

            return $payment;
        }

        $auto = $exact && $method !== self::METHOD_AMOUNT_NAME
            && ($invoice->is_legacy || ! $this->isPaidWithout($invoice, $payment));   // paid twice: a person decides

        $payment->fill([
            'invoice_id' => $invoice->id,
            'match_status' => $auto ? PaymentMatchStatus::Matched : PaymentMatchStatus::Suggested,
            'match_method' => $method,
            'match_confidence' => match (true) {
                $method === self::METHOD_REFERENCE && $exact => 100,
                $method === self::METHOD_INVOICE_NUMBER && $exact => 95,
                $method === self::METHOD_REGISTER_PAID => 90,
                $method === self::METHOD_AMOUNT_NAME => 70,
                default => 50,
            },
            'matched_at' => $auto ? now() : null,
        ])->save();

        if ($auto) {
            $this->settle($invoice, $payment);
        }

        return $payment;
    }

    /**
     * A person confirms a suggestion (or picks another invoice).
     *
     * @throws InvoiceAlreadyPaid when the invoice is already paid without this payment
     */
    public function confirm(Payment $payment, Invoice $invoice, int $userId): Payment
    {
        $invoice->refresh();   // the status as it is now: another payment may have paid it since the page was opened

        if ($this->isPaidWithout($invoice, $payment)) {
            throw new InvoiceAlreadyPaid($invoice);
        }

        $payment->fill([
            'invoice_id' => $invoice->id,
            'match_status' => PaymentMatchStatus::Confirmed,
            'match_method' => $payment->invoice_id === $invoice->id ? $payment->match_method : 'manual',
            'matched_by' => $userId,
            'matched_at' => now(),
        ])->save();

        $this->settle($invoice, $payment);

        return $payment;
    }

    /**
     * True when the invoice is already paid without this payment: other bank payments cover it,
     * or it is a platform invoice that is paid (online payments have no bank line). An old
     * invoice the register marked paid (green) without a bank payment is not paid twice: this
     * payment may be the one the register recorded.
     */
    public function isPaidWithout(Invoice $invoice, Payment $payment): bool
    {
        if ($invoice->status !== InvoiceStatus::Paid) {
            return false;
        }

        $covering = $invoice->payments()->whereIn('match_status', [PaymentMatchStatus::Matched, PaymentMatchStatus::Confirmed]);

        if ($payment->exists && (clone $covering)->whereKey($payment->id)->exists()) {
            return false;   // this payment is one of the payments that paid it
        }

        return ! $invoice->is_legacy || $covering->sum('amount_cents') >= $invoice->total_cents;
    }

    /** A person decides a bank line is not a customer payment (a refund, a transfer between own accounts, ...). */
    public function ignore(Payment $payment, int $userId): Payment
    {
        $payment->fill([
            'invoice_id' => null,
            'match_status' => PaymentMatchStatus::Ignored,
            'match_method' => 'manual',
            'match_confidence' => null,
            'matched_by' => $userId,
            'matched_at' => now(),
        ])->save();

        return $payment;
    }

    /** Marks the invoice paid once the linked payments cover its total. */
    private function settle(Invoice $invoice, Payment $payment): void
    {
        $received = $invoice->payments()->whereIn('match_status', [PaymentMatchStatus::Matched, PaymentMatchStatus::Confirmed])->sum('amount_cents');

        if ($invoice->status === InvoiceStatus::Credited) {
            return;
        }

        $invoice->status = $received >= $invoice->total_cents ? InvoiceStatus::Paid : InvoiceStatus::PartiallyPaid;
        $invoice->paid_at ??= $payment->booked_on;
        $invoice->save();

        if ($invoice->status === InvoiceStatus::Paid && ! $invoice->is_legacy) {
            $this->recheckSuggestionsFor($invoice, $payment);
        }

        $order = $invoice->order;
        if ($invoice->status === InvoiceStatus::Paid && $this->fulfil !== null && $order !== null
            && $order->legacy_ref === null && in_array($order->status, [OrderStatus::Pending, OrderStatus::AwaitingPayment], true)) {
            try {
                $this->fulfil->markPaid($order, "bank:payment-{$payment->id}");
            } catch (Throwable $e) {
                report($e);   // the payment stays matched; finance can complete the order from its page
            }
        }
    }

    /**
     * Other payments that were only suggested for an invoice that is now paid are matched again:
     * amount + name then moves on to another open invoice or leaves the payment unlinked. One that
     * names this invoice (reference or number) stays a suggestion, and confirm() refuses it.
     */
    private function recheckSuggestionsFor(Invoice $invoice, Payment $paidBy): void
    {
        Payment::where('invoice_id', $invoice->id)
            ->where('match_status', PaymentMatchStatus::Suggested)
            ->whereKeyNot($paidBy->id)
            ->orderBy('id')
            ->get()
            ->each(fn (Payment $other) => $this->match($other));
    }

    /** @return array{0: Invoice, 1: string, 2: bool}|null */
    private function byStructuredReference(Payment $payment): ?array
    {
        if (! preg_match('#\+{3}\s*(\d{3})\s*/\s*(\d{4})\s*/\s*(\d{5})\s*\+{3}#', (string) $payment->message, $m)) {
            return null;
        }

        $invoice = Invoice::where('payment_reference', "+++{$m[1]}/{$m[2]}/{$m[3]}+++")->first();

        return $invoice === null ? null : [$invoice, self::METHOD_REFERENCE, $invoice->total_cents === $payment->amount_cents];
    }

    /** @return array{0: Invoice, 1: string, 2: bool}|null */
    private function byInvoiceNumber(Payment $payment): ?array
    {
        $numbers = self::invoiceNumbersIn((string) $payment->message, $payment->booked_on->year);

        if ($numbers === []) {
            return null;
        }

        /** @var Collection<int, Invoice> $candidates */
        $candidates = Invoice::whereIn('number', $numbers)->orderBy('id')->get();

        if ($candidates->isEmpty()) {
            return null;
        }

        $exact = $candidates->first(fn (Invoice $i) => $i->total_cents === $payment->amount_cents);

        return $exact !== null
            ? [$exact, self::METHOD_INVOICE_NUMBER, true]
            : [$candidates->first(), self::METHOD_INVOICE_NUMBER, false];
    }

    /** @return array{0: Invoice, 1: string, 2: bool}|null */
    private function byAmountAndName(Payment $payment): ?array
    {
        $name = Normalise::name($payment->counterparty_name);

        if ($name === '') {
            return null;
        }

        // The database narrows down on the longest word of the name; PHP then compares the whole
        // name without accents and case ("ZOË DOE" = "Zoë Doe", "JOHN MÜLLER" = "John Müller").
        $words = preg_split('/\s+/', mb_strtolower(trim((string) $payment->counterparty_name))) ?: [];
        usort($words, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $words[0]).'%';

        $invoice = Invoice::query()
            ->where('total_cents', $payment->amount_cents)
            ->where('issued_on', '<=', $payment->booked_on)
            // Paid only for old register invoices (rule 4); a paid platform invoice is never suggested again.
            ->where(fn ($q) => $q->whereIn('status', [InvoiceStatus::Open, InvoiceStatus::PartiallyPaid])
                ->orWhere(fn ($q) => $q->where('status', InvoiceStatus::Paid)->where('is_legacy', true)))
            ->where(fn ($q) => $q->where('billing_name', 'ilike', $like)->orWhere('billing_company', 'ilike', $like))
            ->whereDoesntHave('payments', fn ($q) => $q->whereIn('match_status', [PaymentMatchStatus::Matched, PaymentMatchStatus::Confirmed, PaymentMatchStatus::Suggested])
                ->when($payment->exists, fn ($q) => $q->whereKeyNot($payment->id)))   // a re-run may find its own earlier suggestion
            // The latest invoice before the payment: a monthly customer's February transfer pays the
            // February invoice, not January's (oldest-first shifted every month by one).
            ->orderByDesc('issued_on')->orderBy('id')
            ->get()
            ->first(fn (Invoice $i) => in_array($name, [Normalise::name($i->billing_name), Normalise::name($i->billing_company)], true));

        if ($invoice === null) {
            return null;
        }

        $registerPaid = $invoice->is_legacy && $invoice->status === InvoiceStatus::Paid;

        return [$invoice, $registerPaid ? self::METHOD_REGISTER_PAID : self::METHOD_AMOUNT_NAME, true];
    }

    /**
     * Invoice numbers as customers type them in a transfer:
     * "2026-0149", "2026 0032", "20260262", "factuur 2026-0175", "Inv. 0190" (year of the payment), "M26-03-017".
     *
     * @return list<string>
     */
    public static function invoiceNumbersIn(string $message, int $year): array
    {
        $found = [];

        preg_match_all('/\bM(\d{2})-(\d{2})-(\d{3})\b/i', $message, $monthly, PREG_SET_ORDER);

        foreach ($monthly as $m) {
            $found[] = "M{$m[1]}-{$m[2]}-{$m[3]}";
        }

        preg_match_all('/(?<!\d)(20\d{2})[\s\-\/]?(\d{4})(?!\d)/', $message, $full, PREG_SET_ORDER);

        foreach ($full as $m) {
            $found[] = "{$m[1]}-{$m[2]}";
        }

        if ($found === [] && preg_match_all('/\b(?:inv|invoice|factuur|fact|fac)\.?\s*(?:nr\.?\s*|no\.?\s*)?(\d{1,4})\b/i', $message, $short, PREG_SET_ORDER)) {
            foreach ($short as $m) {
                $found[] = sprintf('%d-%04d', $year, (int) $m[1]);
            }
        }

        return array_values(array_unique($found));
    }
}
