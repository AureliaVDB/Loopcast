<?php

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\SubscriptionStatus;
use App\Models\BillingNotice;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\Subscription;
use App\Services\Access\Access;
use App\Services\Billing\BillingRun;
use App\Services\Orders\FulfilOrder;
use Carbon\CarbonImmutable;
use Database\Seeders\ProductSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed([RoleSeeder::class, ProductSeeder::class]);
    $this->customer = Customer::factory()->create(['name' => 'Nora Fixture', 'email' => 'nora@fixture.test', 'country_code' => 'BE', 'vat_number' => null]);
});

function plan(string $code, string $endsOn, array $attributes = []): Subscription
{
    return Subscription::factory()->create([
        'customer_id' => test()->customer->id,
        'product_id' => Product::where('code', $code)->value('id'),
        'status' => SubscriptionStatus::Active,
        'starts_on' => CarbonImmutable::parse($endsOn)->subYear()->addDay()->toDateString(),
        'ends_on' => $endsOn,
        'seats' => $code === 'team' ? 5 : 1,
        ...$attributes,
    ]);
}

function runBilling(string $date): array
{
    test()->travelTo(CarbonImmutable::parse($date)->setTime(7, 0));

    return app(BillingRun::class)->run();
}

function noticeTypes(): array
{
    return BillingNotice::orderBy('id')->get()->map(fn (BillingNotice $n) => $n->type->value.':'.$n->status)->all();
}

it('invoices a yearly plan 30 days before it ends, once', function () {
    $plan = plan('yearly', '2026-12-31');

    expect(runBilling('2026-11-30')['renewal_invoices'])->toBe(0);   // 31 days: not yet
    expect(runBilling('2026-12-01')['renewal_invoices'])->toBe(1);
    expect(runBilling('2026-12-01')['renewal_invoices'])->toBe(0);   // a second run (or a retry) changes nothing
    expect(runBilling('2026-12-02')['renewal_invoices'])->toBe(0);

    $order = Order::where('renews_subscription_id', $plan->id)->sole();
    $invoice = $order->invoices()->sole();
    expect($order->source)->toBe(OrderSource::Renewal)
        ->and($order->status)->toBe(OrderStatus::AwaitingPayment)
        ->and($order->period_ends_on->toDateString())->toBe('2027-12-31')
        ->and($invoice->status)->toBe(InvoiceStatus::Open)
        ->and($invoice->total_cents)->toBe(18029)
        ->and($invoice->due_on->toDateString())->toBe('2026-12-31')
        ->and($invoice->subscription_id)->toBe($plan->id)
        ->and($invoice->payment_reference)->not->toBeNull()
        ->and(noticeTypes())->toBe(['renewal_invoice:pending']);
});

it('leaves stopped plans, single courses and monthly plans out of the yearly renewal', function () {
    plan('yearly', '2026-12-20', ['renews' => false]);
    plan('yearly', '2026-12-20', ['status' => SubscriptionStatus::Cancelled]);
    plan('monthly', '2026-12-20');

    expect(runBilling('2026-12-01')['renewal_invoices'])->toBe(0);
});

it('reminds 14 days before the end and on the last day, while the renewal is unpaid', function () {
    plan('yearly', '2026-12-31');
    runBilling('2026-12-01');

    expect(runBilling('2026-12-16')['renewal_reminders'])->toBe(0)
        ->and(runBilling('2026-12-17')['renewal_reminders'])->toBe(1)
        ->and(runBilling('2026-12-18')['renewal_reminders'])->toBe(0)
        ->and(runBilling('2026-12-31')['renewal_reminders'])->toBe(1);

    // nothing was sent in between: only the newest one is still worth sending
    expect(noticeTypes())->toBe(['renewal_invoice:skipped', 'renewal_14:skipped', 'renewal_0:pending']);
});

it('sends no reminder on top of an invoice mailed this week', function () {
    plan('yearly', '2026-12-10');   // invoiced late, e.g. the first round after going live

    runBilling('2026-12-01');
    expect(noticeTypes())->toBe(['renewal_invoice:pending']);
});

it('extends the plan to the invoiced period when the renewal is paid, early or late', function () {
    $plan = plan('yearly', '2026-12-31');
    runBilling('2026-12-01');
    $order = Order::where('renews_subscription_id', $plan->id)->sole();

    app(FulfilOrder::class)->markPaid($order, 'test');

    expect($plan->fresh()->ends_on->toDateString())->toBe('2027-12-31')
        ->and($order->invoices()->sole()->status)->toBe(InvoiceStatus::Paid)
        ->and(Invoice::count())->toBe(1);

    // the pending invoice mail is no longer needed
    runBilling('2026-12-02');
    expect(noticeTypes())->toBe(['renewal_invoice:skipped']);
});

it('stops access at the end of an unpaid yearly plan, and brings it back when paid', function () {
    $plan = plan('yearly', '2026-12-31');
    runBilling('2026-12-01');

    expect(runBilling('2027-01-01')['expired'])->toBe(1)
        ->and($plan->fresh()->status)->toBe(SubscriptionStatus::Expired)
        ->and(Access::valid(Subscription::query())->whereKey($plan->id)->exists())->toBeFalse();

    app(FulfilOrder::class)->markPaid(Order::where('renews_subscription_id', $plan->id)->sole(), 'test');

    expect($plan->fresh()->status)->toBe(SubscriptionStatus::Active)
        ->and($plan->fresh()->ends_on->toDateString())->toBe('2027-12-31')   // no days gained by paying late
        ->and(Access::valid(Subscription::query())->whereKey($plan->id)->exists())->toBeTrue();
});

it('gives an unpaid team 14 days of grace', function () {
    $team = plan('team', '2026-12-31');
    runBilling('2026-12-01');

    expect(runBilling('2027-01-01'))->toMatchArray(['team_grace_started' => 1, 'expired' => 0])
        ->and($team->fresh()->grace_until->toDateString())->toBe('2027-01-14')
        ->and(Access::valid(Subscription::query())->whereKey($team->id)->exists())->toBeTrue();

    expect(runBilling('2027-01-15')['expired'])->toBe(1)
        ->and(Access::valid(Subscription::query())->whereKey($team->id)->exists())->toBeFalse();
});

it('credits the open renewal invoice when the customer stops the renewal', function () {
    $plan = plan('yearly', '2026-12-31');
    runBilling('2026-12-01');
    $plan->update(['renews' => false]);

    expect(runBilling('2026-12-05')['credited_not_renewing'])->toBe(1);

    $order = Order::where('renews_subscription_id', $plan->id)->sole();
    expect($order->status)->toBe(OrderStatus::Cancelled)
        ->and(Invoice::where('type', InvoiceType::CreditNote)->count())->toBe(1)
        ->and($order->invoices()->where('type', InvoiceType::Invoice)->sole()->status)->toBe(InvoiceStatus::Credited)
        ->and(noticeTypes())->toBe(['renewal_invoice:skipped'])
        ->and($plan->fresh()->ends_on->toDateString())->toBe('2026-12-31');   // paid-for time is kept

    // and it is not invoiced again
    expect(runBilling('2026-12-06'))->toMatchArray(['renewal_invoices' => 0, 'credited_not_renewing' => 0]);
});

it('invoices monthly plans on the 1st, and keeps access during the payment term', function () {
    $plan = plan('monthly', '2026-11-30', ['starts_on' => '2026-11-01']);

    expect(runBilling('2026-12-01')['monthly_invoices'])->toBe(1)
        ->and(runBilling('2026-12-01')['monthly_invoices'])->toBe(0);

    $order = Order::where('renews_subscription_id', $plan->id)->sole();
    $invoice = $order->invoices()->sole();
    expect($order->period_ends_on->toDateString())->toBe('2026-12-31')
        ->and($invoice->total_cents)->toBe(1815)
        ->and($plan->fresh()->grace_until->toDateString())->toBe($invoice->due_on->toDateString())
        ->and(noticeTypes())->toBe(['monthly_invoice:pending']);

    // still watching mid-December although the paid period ended in November
    expect(runBilling('2026-12-15')['expired'])->toBe(0)
        ->and(Access::valid(Subscription::query())->whereKey($plan->id)->exists())->toBeTrue();

    app(FulfilOrder::class)->markPaid($order, 'test');
    expect($plan->fresh())->ends_on->toDateString()->toBe('2026-12-31')
        ->grace_until->toBeNull();
});

it('keeps a monthly plan bought mid-month on its own rhythm', function () {
    $plan = plan('monthly', '2026-12-09', ['starts_on' => '2026-11-10']);

    runBilling('2026-12-01');

    expect(Order::where('renews_subscription_id', $plan->id)->sole()->period_ends_on->toDateString())->toBe('2027-01-09');
});

it('stops a monthly plan that is not paid within its payment term', function () {
    $plan = plan('monthly', '2026-11-30', ['starts_on' => '2026-11-01']);
    runBilling('2026-12-01');
    $due = $plan->fresh()->grace_until;

    expect(runBilling($due->toDateString())['expired'])->toBe(0)
        ->and(runBilling($due->addDay()->toDateString())['expired'])->toBe(1);
});

it('sends a friendly reminder at 7 days overdue and a firm one at 21', function () {
    $invoice = Invoice::factory()->create(['customer_id' => $this->customer->id, 'issued_on' => '2026-10-01', 'due_on' => '2026-10-31']);

    expect(runBilling('2026-11-06')['overdue_reminders'])->toBe(0)
        ->and(runBilling('2026-11-07')['overdue_reminders'])->toBe(1)
        ->and(runBilling('2026-11-08')['overdue_reminders'])->toBe(0);
    BillingNotice::where('invoice_id', $invoice->id)->update(['status' => BillingNotice::SENT]);

    expect(runBilling('2026-11-21')['overdue_reminders'])->toBe(1)
        ->and(runBilling('2026-12-30')['overdue_reminders'])->toBe(0);   // two reminders, then a person takes over

    expect(noticeTypes())->toBe(['overdue_7:sent', 'overdue_21:pending']);
});

it('never reminds about paid invoices or invoices from the old register', function () {
    Invoice::factory()->create(['customer_id' => $this->customer->id, 'due_on' => '2026-10-31', 'status' => InvoiceStatus::Paid]);
    Invoice::factory()->create(['customer_id' => $this->customer->id, 'due_on' => '2026-10-31', 'is_legacy' => true, 'legacy_ref' => 'facturen-2026:row-9']);

    expect(runBilling('2026-11-30')['overdue_reminders'])->toBe(0);
});

it('lists everything 30 days overdue for finance, old register included', function () {
    Invoice::factory()->create(['customer_id' => $this->customer->id, 'due_on' => '2026-10-31']);
    Invoice::factory()->create(['customer_id' => $this->customer->id, 'due_on' => '2026-10-15', 'is_legacy' => true, 'legacy_ref' => 'facturen-2026:row-9']);
    Invoice::factory()->create(['customer_id' => $this->customer->id, 'due_on' => '2026-11-15']);
    Invoice::factory()->create(['customer_id' => $this->customer->id, 'due_on' => '2026-10-01', 'status' => InvoiceStatus::Paid]);

    expect(app(BillingRun::class)->longOverdue(CarbonImmutable::parse('2026-11-30'))->pluck('due_on')->map->toDateString()->all())
        ->toBe(['2026-10-15', '2026-10-31']);
});
