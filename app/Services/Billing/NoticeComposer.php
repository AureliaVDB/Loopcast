<?php

namespace App\Services\Billing;

use App\Enums\NoticeType;
use App\Models\BillingNotice;
use App\Services\Privacy\Anonymiser;
use Illuminate\Support\Str;

/**
 * The text of each billing mail. It lives here, not in n8n, so it is tested and stays the same
 * whoever sends it; n8n delivers it (workflow 2). Plain text, with the payment details a
 * bank app needs and a link to the account page (log in, see the PDF, "Pay online").
 * No payment link in the mail itself: mailed payment links are what phishing looks like.
 */
final class NoticeComposer
{
    /** @return array{to: string, first_name: ?string, subject: string, text: string}|null null: nobody to send it to (erased customer) */
    public function compose(BillingNotice $notice): ?array
    {
        $invoice = $notice->invoice;
        $customer = $invoice->customer;
        if (str_ends_with($customer->email, Anonymiser::ERASED_DOMAIN)) {
            return null;
        }

        $first = Str::of((string) $customer->name)->trim()->before(' ')->toString();
        $order = $invoice->order;
        $plan = $order?->product->name ?? 'your plan';
        $ends = $order?->renewedSubscription?->ends_on?->format('d/m/Y');
        $total = '€ '.number_format($invoice->total_cents / 100, 2, ',', '.');
        $due = $invoice->due_on->format('d/m/Y');
        $period = $order?->period_ends_on?->format('d/m/Y');

        [$subject, $intro] = match ($notice->type) {
            NoticeType::RenewalInvoice => [
                "Your {$plan} renews on {$ends}: invoice {$invoice->number}",
                "Your {$plan} runs until {$ends}. To keep watching without a break, here is the invoice for the next year (until {$period}).",
            ],
            NoticeType::Renewal14 => [
                "14 days left on your {$plan}",
                "Your {$plan} ends on {$ends}, and we have not received the payment for the renewal yet. If you already paid: thank you, it may still be on its way.",
            ],
            NoticeType::Renewal0 => [
                "Your {$plan} ends today",
                "Your {$plan} ends today ({$ends}). Pay the renewal invoice and your access continues right away, with no days lost.",
            ],
            NoticeType::MonthlyInvoice => [
                "Your monthly invoice {$invoice->number}",
                "Here is the invoice for your monthly subscription (until {$period}). You keep watching while we wait for the payment.",
            ],
            NoticeType::Overdue7 => [
                "Reminder: invoice {$invoice->number}",
                "A friendly reminder: we have not received the payment for invoice {$invoice->number} yet; it was due on {$due}. If you already paid: thank you, please ignore this mail.",
            ],
            NoticeType::Overdue21 => [
                "Second reminder: invoice {$invoice->number}",
                "Invoice {$invoice->number} is now three weeks overdue (it was due on {$due}). Please pay it this week, or reply to this mail if something is wrong with it, so we can sort it out together.",
            ],
        };

        $company = (array) config('loopcast.company');
        $account = route('account');
        $text = ($first !== '' ? "Hello {$first}," : 'Hello,')."\n\n{$intro}\n\n"
            ."Invoice: {$invoice->number}\nAmount: {$total}\nDue: {$due}\n\n"
            ."Pay by bank transfer to {$company['iban']} ({$company['name']}), with this reference so it is matched automatically:\n"
            .($invoice->payment_reference ?? $invoice->number)."\n\n"
            ."Or pay online, and download the invoice, on your account page:\n{$account}\n\n"
            ."Questions about this invoice? Just reply to this mail.\n\nThe LoopCasts team";

        return ['to' => $customer->email, 'first_name' => $first !== '' ? $first : null, 'subject' => $subject, 'text' => $text];
    }
}
