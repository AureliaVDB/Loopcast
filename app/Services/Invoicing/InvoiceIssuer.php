<?php

namespace App\Services\Invoicing;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\OrderStatus;
use App\Enums\ProductType;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Services\Vat\CustomerVatCheck;
use App\Services\Vat\VatCalculator;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Issues invoices and credit notes. The only way an invoice comes into existence on the platform.
 *
 * Safe to call twice for the same order (an n8n retry, a double click): the second call
 * returns the invoice of the first one instead of issuing a second invoice.
 */
final class InvoiceIssuer
{
    public function __construct(
        private readonly InvoiceNumberer $numberer,
        private readonly VatCalculator $vat,
        private readonly CustomerVatCheck $vatCheck,
        private readonly InvoicePdf $pdf,
    ) {}

    public function forOrder(Order $order, ?CarbonInterface $issuedOn = null): Invoice
    {
        $issuedOn ??= today();

        if ($order->legacy_ref !== null) {
            throw new DomainException('This order comes from the old order sheet and was invoiced there.');
        }

        // Ask VIES before the transaction: a slow answer must not hold any lock.
        $this->vatCheck->refresh($order->customer);

        $invoice = DB::transaction(function () use ($order, $issuedOn) {
            /** @var Order $order */
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $existing = $order->invoices()->where('type', InvoiceType::Invoice)->first();
            if ($existing !== null) {
                return $existing;
            }

            if ($order->status === OrderStatus::Cancelled) {
                throw new DomainException('A cancelled order is not invoiced.');
            }

            $amount = $order->price_excl_cents - $order->discount_cents;
            if ($amount < 0) {
                throw new DomainException('The discount is larger than the price.');
            }

            $customer = $order->customer;
            $decision = $this->vat->decide($customer);
            $vat = $decision->vatCents($amount);

            $series = $order->product->type === ProductType::Monthly
                ? InvoiceNumberer::monthlySeries($issuedOn)
                : InvoiceNumberer::yearSeries($issuedOn);

            // The number is taken last, so the counter stays locked for as short as possible.
            $sequence = $this->numberer->next($series);

            $invoice = Invoice::create([
                'type' => InvoiceType::Invoice,
                'series' => $series,
                'sequence' => $sequence,
                'number' => InvoiceNumberer::format($series, $sequence),
                'customer_id' => $customer->id,
                'order_id' => $order->id,
                'subscription_id' => $order->renews_subscription_id ?? $order->subscription?->id,
                'issued_on' => $issuedOn->toDateString(),
                'due_on' => $issuedOn->copy()->addDays((int) config('loopcast.company.payment_term_days'))->toDateString(),
                'status' => $order->paid_at !== null ? InvoiceStatus::Paid : InvoiceStatus::Open,
                'paid_at' => $order->paid_at,
                'vat_scheme' => $decision->scheme,
                'vat_rate' => $decision->rate(),
                'amount_excl_cents' => $amount,
                'vat_cents' => $vat,
                'total_cents' => $amount + $vat,
                ...self::billingSnapshot($customer),
            ]);
            $invoice->update(['payment_reference' => StructuredReference::fromNumber($invoice->id)]);

            $order->update([
                'vat_scheme' => $decision->scheme,
                'vat_rate' => $decision->rate(),
                'vat_cents' => $vat,
                'total_cents' => $amount + $vat,
                'status' => $order->status === OrderStatus::Pending ? OrderStatus::AwaitingPayment : $order->status,
            ]);

            return $invoice;
        });

        $this->renderPdf($invoice);

        return $invoice;
    }

    /**
     * Cancels an invoice in full with a credit note: same lines, negative amounts, same VAT rule,
     * next number in the year series. The invoice itself never changes, except its status.
     * Whether money goes back to the customer is Marieke's decision, outside the platform.
     */
    public function creditNote(Invoice $invoice, ?CarbonInterface $issuedOn = null): Invoice
    {
        $issuedOn ??= today();

        $creditNote = DB::transaction(function () use ($invoice, $issuedOn) {
            /** @var Invoice $invoice */
            $invoice = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($invoice->type !== InvoiceType::Invoice) {
                throw new DomainException('Only an invoice can be credited, not a credit note.');
            }
            if ($invoice->status === InvoiceStatus::Credited) {
                throw new DomainException("Invoice {$invoice->number} has already been credited.");
            }

            $series = InvoiceNumberer::yearSeries($issuedOn);
            $sequence = $this->numberer->next($series);

            $creditNote = Invoice::create([
                'type' => InvoiceType::CreditNote,
                'series' => $series,
                'sequence' => $sequence,
                'number' => InvoiceNumberer::format($series, $sequence),
                'customer_id' => $invoice->customer_id,
                'order_id' => $invoice->order_id,
                'subscription_id' => $invoice->subscription_id,
                'credits_invoice_id' => $invoice->id,
                'issued_on' => $issuedOn->toDateString(),
                'due_on' => $issuedOn->toDateString(),
                'status' => InvoiceStatus::Paid,      // settled against the invoice it cancels
                'vat_scheme' => $invoice->vat_scheme,
                'vat_rate' => $invoice->vat_rate,
                'amount_excl_cents' => -$invoice->amount_excl_cents,
                'vat_cents' => -$invoice->vat_cents,
                'total_cents' => -$invoice->total_cents,
                'billing_name' => $invoice->billing_name,
                'billing_company' => $invoice->billing_company,
                'billing_vat_number' => $invoice->billing_vat_number,
                'billing_address' => $invoice->billing_address,
                'billing_country' => $invoice->billing_country,
                'po_number' => $invoice->po_number,
            ]);

            $invoice->update(['status' => InvoiceStatus::Credited]);

            return $creditNote;
        });

        $this->renderPdf($creditNote);

        return $creditNote;
    }

    /** The billing data as it is today: an invoice keeps it, even when the customer moves later. */
    private static function billingSnapshot(Customer $customer): array
    {
        $cityLine = trim(($customer->postal_code ?? '').' '.($customer->city ?? ''));

        return [
            'billing_name' => $customer->name,
            'billing_company' => $customer->company,
            'billing_vat_number' => $customer->vat_number,
            'billing_address' => implode(', ', array_filter([$customer->street, $cityLine])) ?: null,
            'billing_country' => $customer->country_code,
            'po_number' => $customer->po_number,
        ];
    }

    /**
     * The PDF is made after the commit: the invoice is valid without it, and a failed render
     * never costs an invoice number. `invoices:render-pdfs` makes the missing ones later.
     */
    private function renderPdf(Invoice $invoice): void
    {
        if ($invoice->pdf_path !== null) {
            return;
        }

        try {
            $this->pdf->render($invoice);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
