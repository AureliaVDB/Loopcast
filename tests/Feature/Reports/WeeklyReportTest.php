<?php

use App\Enums\OrderStatus;
use App\Enums\ProductType;
use App\Enums\SubscriptionStatus;
use App\Enums\TicketStatus;
use App\Models\AutomationRun;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Models\Ticket;
use App\Services\Automation\AutomationTokens;
use App\Services\Reports\WeeklyReport;
use Database\Seeders\ProductSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    Carbon::setTestNow('2026-12-11 08:00');   // a Friday: the week is Fri 4 to Thu 10 December
    Cache::flush();
    $this->seed([RoleSeeder::class, ProductSeeder::class]);
});

afterEach(function () {
    Carbon::setTestNow();
});

function paidOrder(string $paidAt, ProductType $type, ?Customer $customer = null): Order
{
    return Order::factory()->create([
        'customer_id' => ($customer ?? Customer::factory()->create())->id,
        'product_id' => Product::where('type', $type)->value('id'),
        'status' => OrderStatus::Paid,
        'ordered_at' => $paidAt,
        'paid_at' => $paidAt,
    ]);
}

it('counts the last 7 days and compares them with the week before', function () {
    Invoice::factory()->create(['issued_on' => '2026-12-04', 'amount_excl_cents' => 14900]);
    Invoice::factory()->create(['issued_on' => '2026-12-10', 'amount_excl_cents' => 1500]);
    Invoice::factory()->create(['issued_on' => '2026-12-11', 'amount_excl_cents' => 99900]);   // today: next week
    Invoice::factory()->create(['issued_on' => '2026-11-28', 'amount_excl_cents' => 8200]);    // the week before

    $regular = Customer::factory()->create();
    paidOrder('2026-10-01 10:00', ProductType::Single, $regular);
    paidOrder('2026-12-05 10:00', ProductType::Yearly, $regular);   // paid before: not new
    paidOrder('2026-12-09 10:00', ProductType::Yearly);
    paidOrder('2026-12-10 23:30', ProductType::Monthly);
    paidOrder('2026-12-01 10:00', ProductType::Yearly);              // the week before

    $report = app(WeeklyReport::class)->build();

    expect($report['week'])->toBe(['from' => '2026-12-04', 'to' => '2026-12-10'])
        ->and($report['revenue']['net'])->toBe(16400)
        ->and($report['revenue']['net_before'])->toBe(8200)
        ->and($report['revenue']['invoices'])->toBe(2)
        ->and($report['orders'])->toMatchArray(['paid' => 3, 'paid_before' => 1, 'new_customers' => 2])
        ->and($report['orders']['by_product'])->toBe(['monthly' => 1, 'yearly' => 2]);

    $mail = app(WeeklyReport::class)->mail($report);
    expect($mail['subject'])->toBe('LoopCasts week report 04/12 – 10/12/2026')
        ->and($mail['text'])->toContain('€ 164,00 (+100% on the week before: € 82,00)')
        ->and($mail['text'])->toContain('Paid orders: 3 (+200% on the week before: 1) (monthly 1, yearly 2)');
});

it('reports subscriptions, support and the newsletter, without any customer data', function () {
    $yearly = Product::where('type', ProductType::Yearly)->value('id');
    $customer = Customer::factory()->create(['name' => 'Jos Fixture', 'email' => 'jos@fixture.test']);
    Subscription::factory()->create(['customer_id' => $customer->id, 'product_id' => $yearly, 'ends_on' => '2026-12-20', 'renews' => true]);
    Subscription::factory()->create(['product_id' => $yearly, 'ends_on' => '2026-12-30', 'renews' => false]);
    Subscription::factory()->create(['product_id' => $yearly, 'ends_on' => '2027-06-30']);
    Subscription::factory()->create(['product_id' => $yearly, 'status' => SubscriptionStatus::Expired, 'ends_on' => '2026-12-06']);

    // answered in 2 hours; answered late; unanswered and past its promise; closed this week
    Ticket::factory()->create(['customer_id' => $customer->id, 'received_at' => '2026-12-07 09:00', 'first_response_due_at' => '2026-12-08 09:00', 'first_responded_at' => '2026-12-07 11:00', 'status' => TicketStatus::Waiting]);
    Ticket::factory()->create(['received_at' => '2026-12-04 09:00', 'first_response_due_at' => '2026-12-07 09:00', 'first_responded_at' => '2026-12-08 09:00', 'status' => TicketStatus::Closed, 'closed_at' => '2026-12-09 10:00']);
    Ticket::factory()->create(['received_at' => '2026-12-09 09:00', 'first_response_due_at' => '2026-12-10 09:00']);

    Subscriber::factory()->create(['consent_at' => '2026-12-08 10:00']);
    Subscriber::factory()->create(['consent_at' => '2026-01-08 10:00']);
    Subscriber::factory()->create(['status' => Subscriber::UNSUBSCRIBED, 'email' => null, 'unsubscribed_at' => '2026-12-05 10:00']);

    $report = app(WeeklyReport::class)->build();

    expect($report['subscriptions'])->toMatchArray([
        'active' => 3, 'customers' => 3, 'renewing_30_days' => 1, 'stopping_30_days' => 1, 'ended' => 1,
    ])
        ->and($report['support'])->toBe(['received' => 3, 'closed' => 1, 'open' => 2, 'late' => 2, 'median_first_answer_hours' => 49.0])
        ->and($report['newsletter'])->toMatchArray(['subscribed' => 2, 'new' => 1, 'unsubscribed' => 1]);

    $everything = json_encode($report).app(WeeklyReport::class)->mail($report)['text'];
    expect($everything)->not->toContain('Jos')->not->toContain('fixture.test');
});

it('names the workflows that failed or are late', function () {
    Carbon::setTestNow('2026-12-10 23:00');
    AutomationRun::create(['workflow' => '2 · Renewals and payment reminders', 'status' => 'error', 'node' => 'Run', 'message' => 'timeout']);
    Carbon::setTestNow('2026-12-11 08:00');

    $report = app(WeeklyReport::class)->build();

    expect($report['automation']['failures'])->toBe(1)
        ->and($report['automation']['needs_a_look'])->toContain('2 · Renewals and payment reminders (failing)');
});

it('gives workflow 9 the report with its own token, and nothing else', function () {
    $this->getJson('/api/reports/weekly')->assertUnauthorized();
    $token = app(AutomationTokens::class)->issue('kpi')->plainTextToken;

    $json = $this->withToken($token)->getJson('/api/reports/weekly')->assertOk()->json();
    expect($json)->toHaveKeys(['week', 'revenue', 'orders', 'subscriptions', 'outstanding', 'support', 'newsletter', 'automation', 'mail'])
        ->and($json['mail']['subject'])->toStartWith('LoopCasts week report');

    $this->withToken($token)->getJson('/api/billing/overdue')->assertForbidden();
    $this->app['auth']->forgetGuards();   // the test client would otherwise keep the first token's login
    $this->withToken(app(AutomationTokens::class)->issue('monitoring')->plainTextToken)->getJson('/api/reports/weekly')->assertForbidden();
});

it('shows the report on the command line', function () {
    $this->artisan('report:weekly')
        ->expectsOutputToContain('LoopCasts week report 04/12 – 10/12/2026')
        ->expectsOutputToContain('Customers with an active subscription now: 0 of the goal 3.000 (0%)')
        ->assertSuccessful();
});
