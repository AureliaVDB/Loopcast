<?php

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMatchStatus;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payments\PaymentMatcher;

function openInvoice(array $attributes = []): Invoice
{
    return Invoice::factory()->create([
        'number' => '2026-0300', 'series' => '2026', 'sequence' => 300,
        'issued_on' => '2026-07-01', 'status' => InvoiceStatus::Open,
        'total_cents' => 18029, 'billing_name' => 'Zoë Fixture', ...$attributes,
    ]);
}

function payment(array $attributes = []): Payment
{
    return Payment::factory()->create([
        'booked_on' => '2026-07-10', 'amount_cents' => 18029, 'invoice_id' => null,
        'match_status' => PaymentMatchStatus::Unmatched, 'match_method' => null, ...$attributes,
    ]);
}

it('matches on the structured reference and marks the invoice paid', function () {
    $invoice = openInvoice(['payment_reference' => '+++090/9337/55493+++']);
    $payment = app(PaymentMatcher::class)->match(payment(['message' => '+++090/9337/55493+++']));

    expect($payment->match_status)->toBe(PaymentMatchStatus::Matched)
        ->and($payment->match_method)->toBe(PaymentMatcher::METHOD_REFERENCE)
        ->and($payment->match_confidence)->toBe(100)
        ->and($invoice->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($invoice->fresh()->paid_at->toDateString())->toBe('2026-07-10');
});

it('only suggests when the invoice number is right but the amount is not', function () {
    $invoice = openInvoice();
    $payment = app(PaymentMatcher::class)->match(payment(['message' => 'factuur 2026-0300', 'amount_cents' => 17029]));

    expect($payment->match_status)->toBe(PaymentMatchStatus::Suggested)
        ->and($payment->invoice_id)->toBe($invoice->id)
        ->and($invoice->fresh()->status)->toBe(InvoiceStatus::Open);
});

it('suggests on amount and name, ignoring accents and capitals', function () {
    $invoice = openInvoice();
    $payment = app(PaymentMatcher::class)->match(payment(['counterparty_name' => 'ZOE FIXTURE', 'message' => 'loopcasts']));

    expect($payment->match_status)->toBe(PaymentMatchStatus::Suggested)
        ->and($payment->match_method)->toBe(PaymentMatcher::METHOD_AMOUNT_NAME)
        ->and($payment->invoice_id)->toBe($invoice->id);
});

it('suggests on amount and name when the bank writes the name in capitals', function () {
    $invoice = openInvoice();
    $payment = app(PaymentMatcher::class)->match(payment(['counterparty_name' => 'ZOË FIXTURE', 'message' => 'loopcasts']));

    expect($payment->match_status)->toBe(PaymentMatchStatus::Suggested)
        ->and($payment->match_method)->toBe(PaymentMatcher::METHOD_AMOUNT_NAME)
        ->and($payment->invoice_id)->toBe($invoice->id)
        ->and($invoice->fresh()->status)->toBe(InvoiceStatus::Open);   // a suggestion does not mark anything paid
});

it('settles the invoice only when a person confirms a suggestion', function () {
    $invoice = openInvoice();
    $staff = User::factory()->create();
    $matcher = app(PaymentMatcher::class);
    $payment = $matcher->match(payment(['counterparty_name' => 'Zoë Fixture']));

    $matcher->confirm($payment, $invoice, $staff->id);

    expect($payment->fresh()->match_status)->toBe(PaymentMatchStatus::Confirmed)
        ->and($payment->fresh()->matched_by)->toBe($staff->id)
        ->and($invoice->fresh()->status)->toBe(InvoiceStatus::Paid);
});

it('never changes a payment that a person already confirmed or ignored', function () {
    openInvoice();
    $ignored = payment(['message' => 'factuur 2026-0300', 'match_status' => PaymentMatchStatus::Ignored]);

    expect(app(PaymentMatcher::class)->match($ignored)->match_status)->toBe(PaymentMatchStatus::Ignored)
        ->and($ignored->fresh()->invoice_id)->toBeNull();
});
