<?php

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentMatchStatus;
use App\Enums\PaymentSource;
use App\Enums\SubscriptionStatus;
use App\Models\AutomationEvent;
use App\Models\AutomationRun;
use App\Models\BankStatement;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\Ticket;
use App\Services\Reports\EvaluationReport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

beforeEach(function () {
    Carbon::setTestNow('2026-12-07 10:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

function uploadedStatement(): BankStatement
{
    return BankStatement::create([
        'file_name' => 'kbc.csv',
        'sha256' => hash('sha256', Str::random()),
        'status' => BankStatement::DONE,
    ]);
}

it('counts duplicate and missing invoice numbers apart for the old register and the platform', function () {
    foreach ([1, 2, 2, 5] as $sequence) {       // 2 used twice, 3 and 4 missing
        Invoice::factory()->create(['series' => '2025', 'sequence' => $sequence, 'number' => "2025-{$sequence}", 'is_legacy' => true]);
    }
    foreach ([284, 285, 286] as $sequence) {
        Invoice::factory()->create(['sequence' => $sequence, 'number' => "2026-0{$sequence}"]);
    }

    $numbers = (new EvaluationReport)->sections()['Invoice numbers'];

    expect($numbers)->toMatchArray([
        'old register: invoices' => 4,
        'old register: numbers used twice' => 1,
        'old register: numbers missing' => 2,
        'platform: invoices' => 3,
        'platform: numbers used twice' => 0,
        'platform: numbers missing' => 0,
    ]);
});

it('shows how many payments were matched without a person, per source', function () {
    Payment::factory()->count(3)->create(['match_status' => PaymentMatchStatus::Suggested]);
    Payment::factory()->create(['match_status' => PaymentMatchStatus::Matched]);

    $statement = uploadedStatement();
    Payment::factory()->count(3)->create(['bank_statement_id' => $statement->id, 'match_status' => PaymentMatchStatus::Matched]);
    Payment::factory()->create(['bank_statement_id' => $statement->id, 'match_status' => PaymentMatchStatus::Confirmed]);
    Payment::factory()->create(['source' => PaymentSource::Fake, 'match_status' => PaymentMatchStatus::Matched]);

    $sections = (new EvaluationReport)->sections();

    expect($sections['Payments: old bank export (imported)'])->toMatchArray(['payments' => 4, 'matched without a person' => '1 (25%)'])
        ->and($sections['Payments: uploaded bank statements'])->toMatchArray([
            'payments' => 4,
            'confirmed' => 1,
            'matched without a person' => '3 (75%)',
            'needed a person (suggested, confirmed, unmatched)' => '1 (25%)',
        ])
        ->and($sections['Payments: online'])->toMatchArray(['payments' => 1, 'matched without a person' => '1 (100%)']);
});

it('measures the days from a bank booking to access', function () {
    $statement = uploadedStatement();
    foreach ([[3, '2026-12-01'], [1, '2026-12-03']] as [$days, $booked]) {
        $order = Order::factory()->create(['status' => OrderStatus::Paid, 'paid_at' => Carbon::parse($booked)->addDays($days)]);
        $invoice = Invoice::factory()->create(['order_id' => $order->id, 'customer_id' => $order->customer_id]);
        Payment::factory()->create([
            'bank_statement_id' => $statement->id, 'booked_on' => $booked,
            'invoice_id' => $invoice->id, 'match_status' => PaymentMatchStatus::Matched,
        ]);
    }

    expect((new EvaluationReport)->sections()['Waiting for access after a bank transfer'])->toMatchArray([
        'orders completed by a bank payment' => 2,
        'days from booking to access: median' => 2.0,
        'days from booking to access: longest' => 3,
    ]);
});

it('counts plans with access, expired plans, and active plans past their end that give no access', function () {
    Subscription::factory()->create();                                                             // access
    Subscription::factory()->create(['ends_on' => '2026-12-01', 'grace_until' => '2026-12-15']);  // team grace: access
    Subscription::factory()->create(['ends_on' => '2026-12-01']);                                 // waiting for the round
    Subscription::factory()->create(['status' => SubscriptionStatus::Expired, 'ends_on' => '2026-11-01']);

    expect((new EvaluationReport)->sections()['Renewals and expiry'])->toMatchArray([
        'plans with access today' => 2,
        'plans marked expired' => 1,
        'status active, but past the end date and grace (no access)' => 1,
    ]);
});

it('compares the old mailbox with platform tickets', function () {
    $received = Carbon::parse('2026-12-01 09:00');           // a Tuesday: due Wednesday 09:00
    $old = ['received_at' => $received, 'first_response_due_at' => $received->copy()->addWeekday(), 'closed_at' => $received];
    Ticket::factory()->create($old + ['legacy_ref' => 'old-1', 'first_responded_at' => $received->copy()->addHours(4)]);
    Ticket::factory()->create($old + ['legacy_ref' => 'old-2', 'first_responded_at' => $received->copy()->addHours(30)]);
    Ticket::factory()->create($old + ['legacy_ref' => 'old-3']);                                    // never answered

    Ticket::factory()->create(['received_at' => $received, 'first_response_due_at' => $received->copy()->addWeekday()]); // overdue now
    Ticket::factory()->create(['risk_flags' => ['spoofed_sender'], 'category_source' => 'rules']);
    Ticket::factory()->create(['category_source' => 'ai', 'draft_source' => 'template:password']);

    $sections = (new EvaluationReport)->sections();

    expect($sections['Support: old mailbox (imported)'])->toMatchArray([
        'mails (tickets)' => 3,
        'answered' => 2,
        'answered within 1 working day' => 1,
        'first answer, median hours' => 17.0,
    ])->and($sections['Support: platform tickets'])->toMatchArray([
        'mails (tickets)' => 3,
        'not answered, past the deadline' => 1,
        'flagged as an attack' => 1,
        'sorted by: ai' => 1,
        'sorted by: rules' => 2,
        'with a draft answer' => 1,
    ]);
});

it('counts automation runs, failures and events, and can start from a date', function () {
    AutomationRun::create(['workflow' => '1 · Order paid → onboarding', 'status' => 'success']);
    AutomationRun::create(['workflow' => '1 · Order paid → onboarding', 'status' => 'error', 'message' => 'SMTP down']);
    $order = Order::factory()->create(['source' => OrderSource::Webshop]);
    AutomationEvent::create(['uuid' => (string) Str::uuid(), 'type' => 'order.paid', 'status' => 'delivered', 'subject_type' => $order->getMorphClass(), 'subject_id' => $order->id]);
    Order::factory()->create(['source' => OrderSource::LegacyImport]);

    $sections = (new EvaluationReport)->sections();
    expect($sections['Automation (n8n)'])->toMatchArray([
        'runs: 1 · Order paid → onboarding (error)' => 1,
        'failed runs reported by workflow 8' => 1,
        'events to n8n: delivered' => 1,
    ])->and($sections['Orders'])->toMatchArray(['orders: webshop' => 1, 'waiting for payment' => 1]);

    $later = (new EvaluationReport(Carbon::parse('2026-12-08')))->sections();
    expect($later['Automation (n8n)']['failed runs reported by workflow 8'])->toBe(0)
        ->and($later['Orders']['orders: webshop'])->toBe(0);
});

it('prints counts only: no names, e-mail addresses or account numbers', function () {
    $payment = Payment::factory()->create(['counterparty_name' => 'Jana Peeters', 'counterparty_iban' => 'BE71096123456769']);
    $ticket = Ticket::factory()->create(['requester_email' => 'jana@example.org', 'requester_name' => 'Jana']);

    $this->artisan('report:evaluation')
        ->doesntExpectOutputToContain('Jana')
        ->doesntExpectOutputToContain('jana@example.org')
        ->doesntExpectOutputToContain('BE71096123456769')
        ->expectsOutputToContain('Invoice numbers')
        ->assertSuccessful();

    $this->artisan('report:evaluation --since=yesterday')->assertExitCode(2);
});
