<?php

use App\Enums\InvoiceStatus;
use App\Enums\NoticeType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMatchStatus;
use App\Enums\Role;
use App\Enums\SubscriptionStatus;
use App\Filament\Resources\BillingNotices\BillingNoticeResource;
use App\Models\AutomationEvent;
use App\Models\BillingNotice;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Automation\AutomationTokens;
use App\Services\Billing\BillingRun;
use App\Services\Billing\NoticeComposer;
use App\Services\Orders\FulfilOrder;
use App\Services\Payments\PaymentMatcher;
use App\Services\Privacy\Anonymiser;
use App\Services\Privacy\RetentionPruner;
use Carbon\CarbonImmutable;
use Database\Seeders\ProductSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed([RoleSeeder::class, ProductSeeder::class]);
    config(['app.url' => 'http://loopcast.ddev.site']);
    $this->user = User::factory()->create(['email' => 'nora@fixture.test'])->assignRole(Role::Customer->value);
    $this->customer = Customer::factory()->create([
        'user_id' => $this->user->id, 'name' => 'Nora Fixture', 'email' => 'nora@fixture.test',
        'street' => 'Teststraat 3', 'country_code' => 'BE', 'vat_number' => null,
    ]);
    $this->plan = Subscription::factory()->create([
        'customer_id' => $this->customer->id, 'product_id' => Product::where('code', 'yearly')->value('id'),
        'status' => SubscriptionStatus::Active, 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31',
    ]);
    $this->travelTo(CarbonImmutable::parse('2026-12-01 07:00'));
    app(BillingRun::class)->run();
    $this->order = Order::where('renews_subscription_id', $this->plan->id)->sole();
    $this->invoice = $this->order->invoices()->sole();
});

function billingToken(string $workflow = 'billing'): string
{
    return app(AutomationTokens::class)->issue($workflow)->plainTextToken;
}

it('refuses the billing API without the billing token', function () {
    $this->postJson('/api/billing/run')->assertUnauthorized();
    $this->withToken(billingToken('support'))->postJson('/api/billing/run')->assertForbidden();
    $this->withToken(billingToken('support'))->getJson('/api/billing/notices')->assertForbidden();
    $this->withToken(billingToken('onboarding'))->getJson('/api/billing/overdue')->assertForbidden();
});

it('runs the round and hands n8n each mail once', function () {
    $token = billingToken();

    $this->withToken($token)->postJson('/api/billing/run')->assertOk()
        ->assertJsonPath('date', '2026-12-01')->assertJsonPath('done.notices_pending', 1);

    $data = $this->withToken($token)->getJson('/api/billing/notices')->assertOk()->json('data');
    expect($data)->toHaveCount(1)
        ->and($data[0]['type'])->toBe('renewal_invoice')
        ->and($data[0]['mail']['to'])->toBe('nora@fixture.test')
        ->and($data[0]['mail']['subject'])->toBe("Your Yearly subscription renews on 31/12/2026: invoice {$this->invoice->number}");
    expect(json_encode($data))->not->toContain('Teststraat');

    $this->withToken($token)->postJson("/api/billing/notices/{$data[0]['id']}/sent")->assertOk()->assertJsonPath('status', 'sent');
    expect($this->withToken($token)->getJson('/api/billing/notices')->json('data'))->toBe([]);
});

it('writes a plain mail with the bank details and no payment link', function () {
    $mail = app(NoticeComposer::class)->compose(BillingNotice::sole());

    expect($mail['first_name'])->toBe('Nora')
        ->and($mail['text'])->toStartWith('Hello Nora,')
        ->toContain($this->invoice->number)
        ->toContain('€ 180,29')
        ->toContain('31/12/2026')
        ->toContain((string) $this->invoice->payment_reference)
        ->toContain((string) config('loopcast.company.iban'))
        ->toContain('loopcast.ddev.site/account')
        ->not->toContain('/checkout/');
});

it('has a text for every kind of billing mail', function (NoticeType $type) {
    $notice = BillingNotice::create(['type' => $type, 'invoice_id' => Invoice::factory()->create(['customer_id' => $this->customer->id])->id, 'status' => BillingNotice::PENDING]);

    expect(app(NoticeComposer::class)->compose($notice))->subject->not->toBe('')->text->toContain('Hello Nora,');
})->with(NoticeType::cases());

it('sends nothing to an erased customer', function () {
    $this->customer->update(['email' => 'erased-1'.Anonymiser::ERASED_DOMAIN]);

    expect($this->withToken(billingToken())->getJson('/api/billing/notices')->json('data'))->toBe([])
        ->and(BillingNotice::sole())->status->toBe(BillingNotice::SKIPPED)->skip_reason->toBe('customer erased');
});

it('gives finance the overdue list without customer contact data', function () {
    $old = Invoice::factory()->create(['customer_id' => $this->customer->id, 'billing_name' => 'Nora Fixture', 'due_on' => '2026-10-15', 'total_cents' => 18029]);

    $json = $this->withToken(billingToken())->getJson('/api/billing/overdue')->assertOk()->json();

    expect($json['count'])->toBe(1)
        ->and($json['invoices'][0])->toBe(['number' => $old->number, 'total_cents' => 18029, 'days_overdue' => 47, 'old_register' => false])
        ->and($json['mail']['text'])->toContain($old->number)->toContain('€ 180,29');
    expect(json_encode($json))->not->toContain('Nora')->not->toContain('fixture.test')->not->toContain('Teststraat');
});

it('lets the customer pay their own open renewal online', function () {
    $this->actingAs($this->user)->post("/account/invoices/{$this->invoice->id}/pay")
        ->assertRedirectContains('/checkout/orders/'.$this->order->id.'/pay');

    $other = Invoice::factory()->create();
    $this->actingAs($this->user)->post("/account/invoices/{$other->id}/pay")->assertNotFound();

    $this->invoice->update(['status' => InvoiceStatus::Paid]);
    $this->actingAs($this->user)->post("/account/invoices/{$this->invoice->id}/pay")
        ->assertRedirect('/account')->assertSessionHas('status');
});

it('lets the customer stop and resume their own renewal', function () {
    $this->actingAs($this->user)->get('/account')->assertOk()->assertSee('Stop renewal')->assertSee('Pay online');

    $this->actingAs($this->user)->post("/account/subscriptions/{$this->plan->id}/renewal", ['renews' => '0'])->assertRedirect('/account');
    expect($this->plan->fresh()->renews)->toBeFalse();

    $this->actingAs($this->user)->post("/account/subscriptions/{$this->plan->id}/renewal", ['renews' => '1']);
    expect($this->plan->fresh()->renews)->toBeTrue();

    $someoneElses = Subscription::factory()->create();
    $this->actingAs($this->user)->post("/account/subscriptions/{$someoneElses->id}/renewal", ['renews' => '0'])->assertNotFound();
    expect($someoneElses->fresh()->renews)->toBeTrue();
});

it('extends the plan when the bank payment is matched', function () {
    $payment = Payment::factory()->create(['booked_on' => '2026-12-05', 'amount_cents' => 18029, 'message' => $this->invoice->payment_reference]);

    app(PaymentMatcher::class)->match($payment);

    expect($payment->fresh()->match_status)->toBe(PaymentMatchStatus::Matched)
        ->and($this->order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($this->plan->fresh()->ends_on->toDateString())->toBe('2027-12-31')
        ->and(Invoice::count())->toBe(1);
});

it('completes nothing from the legacy bank import (it can be a dry run)', function () {
    $payment = Payment::factory()->create(['booked_on' => '2026-12-05', 'amount_cents' => 18029, 'message' => $this->invoice->payment_reference]);

    (new PaymentMatcher(fulfil: null))->match($payment);

    expect($this->invoice->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($this->order->fresh()->status)->toBe(OrderStatus::AwaitingPayment)
        ->and($this->plan->fresh()->ends_on->toDateString())->toBe('2026-12-31');
});

it('tells n8n onboarding that a paid renewal is not a new customer', function () {
    app(FulfilOrder::class)->markPaid($this->order, 'test');
    $token = billingToken('onboarding');
    $event = AutomationEvent::where('type', 'order.paid')->sole();

    $this->withToken($token)->getJson("/api/events/{$event->uuid}")->assertOk()->assertJsonPath('data.is_renewal', true);
});

it('deletes the billing mail log after 2 years, but never an unsent mail', function () {
    $sent = BillingNotice::sole();
    $sent->update(['status' => BillingNotice::SENT]);
    $pending = BillingNotice::create(['type' => NoticeType::Overdue7, 'invoice_id' => $this->invoice->id, 'status' => BillingNotice::PENDING]);

    $this->travelTo(now()->addYears(2)->addDay());

    expect(app(RetentionPruner::class)->run()['billing_mails_deleted'])->toBe(1)
        ->and(BillingNotice::pluck('id')->all())->toBe([$pending->id]);
});

it('shows the billing mails to whoever may see invoices', function () {
    $finance = User::factory()->withTwoFactor()->create()->assignRole(Role::Finance->value);
    $support = User::factory()->withTwoFactor()->create()->assignRole(Role::Support->value);   // answers "did I get a reminder?"
    $content = User::factory()->withTwoFactor()->create()->assignRole(Role::Content->value);

    $this->actingAs($finance)->get(BillingNoticeResource::getUrl('index'))->assertOk()->assertSee($this->invoice->number);
    $this->actingAs($support)->get(BillingNoticeResource::getUrl('index'))->assertOk();
    $this->actingAs($content)->get(BillingNoticeResource::getUrl('index'))->assertForbidden();
});
