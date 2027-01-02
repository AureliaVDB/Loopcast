<?php

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMatchStatus;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payments\InvoiceAlreadyPaid;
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

it('links amount and name on its own when the old register already marked the invoice paid', function () {
    $invoice = openInvoice(['is_legacy' => true, 'status' => InvoiceStatus::Paid, 'paid_at' => '2026-07-05']);
    $payment = app(PaymentMatcher::class)->match(payment(['counterparty_name' => 'ZOE FIXTURE', 'message' => 'loopcasts']));

    expect($payment->match_status)->toBe(PaymentMatchStatus::Matched)
        ->and($payment->match_method)->toBe(PaymentMatcher::METHOD_REGISTER_PAID)
        ->and($payment->invoice_id)->toBe($invoice->id)
        ->and($invoice->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($invoice->fresh()->paid_at->toDateString())->toBe('2026-07-05');   // the register's date stays
});

it('still only suggests amount and name for an old invoice that is open', function () {
    openInvoice(['is_legacy' => true]);
    $payment = app(PaymentMatcher::class)->match(payment(['counterparty_name' => 'Zoë Fixture']));

    expect($payment->match_status)->toBe(PaymentMatchStatus::Suggested)
        ->and($payment->match_method)->toBe(PaymentMatcher::METHOD_AMOUNT_NAME);
});

it('picks the latest invoice before the payment when a customer pays the same amount every month', function () {
    openInvoice(['number' => 'M26-01-001', 'series' => 'M26-01', 'sequence' => 1, 'issued_on' => '2026-01-05']);
    $february = openInvoice(['number' => 'M26-02-001', 'series' => 'M26-02', 'sequence' => 1, 'issued_on' => '2026-02-05']);
    openInvoice(['number' => 'M26-03-001', 'series' => 'M26-03', 'sequence' => 1, 'issued_on' => '2026-03-05']);

    $payment = app(PaymentMatcher::class)->match(payment(['counterparty_name' => 'Zoë Fixture', 'booked_on' => '2026-02-12']));

    expect($payment->invoice_id)->toBe($february->id);
});

it('upgrades an earlier suggestion when it is checked again', function () {
    $invoice = openInvoice(['is_legacy' => true, 'status' => InvoiceStatus::Paid]);
    $payment = payment(['counterparty_name' => 'Zoë Fixture', 'invoice_id' => $invoice->id,
        'match_status' => PaymentMatchStatus::Suggested, 'match_method' => PaymentMatcher::METHOD_AMOUNT_NAME]);

    $payment = app(PaymentMatcher::class)->match($payment);

    expect($payment->match_status)->toBe(PaymentMatchStatus::Matched)
        ->and($payment->invoice_id)->toBe($invoice->id);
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

it('refuses to confirm a payment for a platform invoice that was already paid online', function () {
    $invoice = openInvoice(['status' => InvoiceStatus::Paid, 'paid_at' => '2026-07-02']);   // Stripe: no bank line
    $payment = payment(['counterparty_name' => 'Zoë Fixture', 'invoice_id' => $invoice->id,
        'match_status' => PaymentMatchStatus::Suggested, 'match_method' => PaymentMatcher::METHOD_AMOUNT_NAME]);

    expect(fn () => app(PaymentMatcher::class)->confirm($payment, $invoice, User::factory()->create()->id))
        ->toThrow(InvoiceAlreadyPaid::class);

    expect($payment->fresh()->match_status)->toBe(PaymentMatchStatus::Suggested)
        ->and($payment->fresh()->matched_by)->toBeNull();
});

it('refuses to confirm a second payment when another bank payment already paid the invoice, old or new', function (bool $legacy) {
    $invoice = openInvoice(['is_legacy' => $legacy, 'payment_reference' => '+++090/9337/55493+++']);
    $matcher = app(PaymentMatcher::class);
    $first = $matcher->match(payment(['message' => '+++090/9337/55493+++']));
    $second = payment(['counterparty_name' => 'Zoë Fixture', 'booked_on' => '2026-07-12']);

    expect($first->match_status)->toBe(PaymentMatchStatus::Matched)
        ->and(fn () => $matcher->confirm($second, $invoice, User::factory()->create()->id))->toThrow(InvoiceAlreadyPaid::class)
        ->and($invoice->payments()->whereIn('match_status', [PaymentMatchStatus::Matched, PaymentMatchStatus::Confirmed])->count())->toBe(1);
})->with(['platform invoice' => false, 'old invoice' => true]);

it('still lets a person confirm the bank payment behind an old invoice the register marked paid', function () {
    $invoice = openInvoice(['is_legacy' => true, 'status' => InvoiceStatus::Paid]);
    $payment = payment(['counterparty_name' => 'Someone Else']);

    app(PaymentMatcher::class)->confirm($payment, $invoice, User::factory()->create()->id);

    expect($payment->fresh()->match_status)->toBe(PaymentMatchStatus::Confirmed);
});

it('only suggests a reference payment for a platform invoice that is already paid', function () {
    $invoice = openInvoice(['status' => InvoiceStatus::Paid, 'paid_at' => '2026-07-02', 'payment_reference' => '+++090/9337/55493+++']);
    $payment = app(PaymentMatcher::class)->match(payment(['message' => '+++090/9337/55493+++']));

    expect($payment->match_status)->toBe(PaymentMatchStatus::Suggested)
        ->and($payment->invoice_id)->toBe($invoice->id);
});

it('never suggests amount and name for a platform invoice that is already paid', function () {
    openInvoice(['status' => InvoiceStatus::Paid, 'paid_at' => '2026-07-02']);
    $payment = app(PaymentMatcher::class)->match(payment(['counterparty_name' => 'Zoë Fixture']));

    expect($payment->match_status)->toBe(PaymentMatchStatus::Unmatched)
        ->and($payment->invoice_id)->toBeNull();
});

it('checks the other suggestions again when a platform invoice gets paid', function () {
    $older = openInvoice(['number' => '2026-0299', 'sequence' => 299, 'issued_on' => '2026-06-01']);
    $invoice = openInvoice(['payment_reference' => '+++090/9337/55493+++']);
    $matcher = app(PaymentMatcher::class);
    $suggested = $matcher->match(payment(['counterparty_name' => 'Zoë Fixture', 'booked_on' => '2026-07-05']));
    $alone = payment(['counterparty_name' => 'Zoë Fixture', 'booked_on' => '2026-07-06', 'invoice_id' => $invoice->id,
        'match_status' => PaymentMatchStatus::Suggested, 'match_method' => PaymentMatcher::METHOD_AMOUNT_NAME]);

    expect($suggested->invoice_id)->toBe($invoice->id);   // the latest invoice first

    $matcher->match(payment(['message' => '+++090/9337/55493+++']));

    expect($invoice->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($suggested->fresh()->invoice_id)->toBe($older->id)        // moved on to the open invoice
        ->and($suggested->fresh()->match_status)->toBe(PaymentMatchStatus::Suggested)
        ->and($alone->fresh()->invoice_id)->toBeNull()                  // nothing else fits: a person looks
        ->and($alone->fresh()->match_status)->toBe(PaymentMatchStatus::Unmatched)
        ->and($older->fresh()->status)->toBe(InvoiceStatus::Open);      // a suggestion marks nothing paid
});
