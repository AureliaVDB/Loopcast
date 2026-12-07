<?php

use App\Enums\CourseStatus;
use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\ProductType;
use App\Enums\Role;
use App\Events\OrderPaid;
use App\Livewire\Checkout;
use App\Mail\OrderConfirmed;
use App\Models\Course;
use App\Models\CoursePurchase;
use App\Models\Customer;
use App\Models\DiscountCode;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Orders\FulfilOrder;
use App\Services\Payments\PaymentGateway;
use Database\Seeders\ProductSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed([RoleSeeder::class, ProductSeeder::class]);
    $this->yearly = Product::where('code', 'yearly')->firstOrFail();
});

function fillCheckout($component, array $overrides = [])
{
    $fields = ['email' => 'new.buyer@fixture.test', 'name' => 'Nora Fixture', 'street' => 'Teststraat 3', 'postal_code' => '9000', 'city' => 'Gent', 'country_code' => 'BE', ...$overrides];
    foreach ($fields as $field => $value) {
        $component->set($field, $value);
    }

    return $component;
}

it('turns the form into a pending order and a login without password, then sends the buyer to pay', function () {
    $component = fillCheckout(Livewire::test(Checkout::class, ['product' => $this->yearly]))->call('submit');

    $order = Order::latest('id')->firstOrFail();
    $component->assertRedirectContains('/checkout/orders/'.$order->id.'/pay');

    $user = User::where('email', 'new.buyer@fixture.test')->firstOrFail();
    expect($order->status)->toBe(OrderStatus::Pending)
        ->and($order->price_excl_cents)->toBe(14900)
        ->and($order->customer->user_id)->toBe($user->id)
        ->and($order->customer->street)->toBe('Teststraat 3')
        ->and($user->password)->toBeNull()
        ->and($user->hasRole(Role::Customer->value))->toBeTrue();
});

it('asks for every field the old order mails forgot', function () {
    Livewire::test(Checkout::class, ['product' => $this->yearly])
        ->set('vat_number', 'NL123456789B01')
        ->call('submit')
        ->assertHasErrors(['email' => 'required', 'name' => 'required', 'street' => 'required', 'postal_code' => 'required', 'city' => 'required', 'company' => 'required_with']);

    expect(Order::count())->toBe(0);
});

it('refuses to order into an existing account without logging in', function () {
    User::factory()->create(['email' => 'known@fixture.test']);

    fillCheckout(Livewire::test(Checkout::class, ['product' => $this->yearly]), ['email' => 'Known@Fixture.test '])
        ->call('submit')
        ->assertSet('accountExists', true)
        ->assertSee('already has an account');

    expect(Order::count())->toBe(0);
});

it('uses the logged-in buyer\'s own customer record and keeps their e-mail', function () {
    $user = User::factory()->create(['email' => 'me@fixture.test'])->assignRole(Role::Customer->value);
    $customer = Customer::factory()->create(['user_id' => $user->id, 'email' => 'me@fixture.test', 'city' => 'Brugge']);

    $component = Livewire::actingAs($user)->test(Checkout::class, ['product' => $this->yearly])
        ->assertSet('email', 'me@fixture.test')->assertSet('city', 'Brugge');
    fillCheckout($component, ['email' => 'someone.else@fixture.test', 'city' => 'Antwerpen'])->call('submit');

    $order = Order::latest('id')->firstOrFail();
    expect($order->customer_id)->toBe($customer->id)
        ->and($customer->fresh()->city)->toBe('Antwerpen')
        ->and($customer->fresh()->email)->toBe('me@fixture.test');
});

it('shows the VAT before paying: 21% in Belgium, reverse charge for a confirmed EU company', function () {
    Livewire::test(Checkout::class, ['product' => $this->yearly])
        ->assertSee('€ 31,29')->assertSee('€ 180,29')
        ->set('country_code', 'NL')->set('company', 'Fixture BV')->set('vat_number', 'nl 123456789 b01')
        ->assertSee('Valid (EU VIES)')->assertSee('€ 149,00')->assertDontSee('€ 180,29')
        ->set('vat_number', 'NL123456000B01')   // the fake VIES rejects ...000
        ->assertSee('Not found in the EU VIES register');
});

it('applies a valid discount code and explains a refused one', function () {
    DiscountCode::create(['code' => 'summer26', 'percent_off' => 20, 'product_type' => ProductType::Yearly, 'valid_until' => today()->addWeek()]);
    DiscountCode::create(['code' => 'OLDCODE', 'percent_off' => 50, 'valid_until' => today()->subDay()]);

    $component = Livewire::test(Checkout::class, ['product' => $this->yearly])
        ->set('discount_code', ' Summer26 ')->assertSee('20% off applied')->assertSee('- € 29,80')->assertSee('€ 144,23')
        ->set('discount_code', 'OLDCODE')->assertSee('This code has expired')
        ->set('discount_code', 'NOPE')->assertSee('This code does not exist');

    fillCheckout($component, ['discount_code' => 'SUMMER26'])->call('submit');
    expect(Order::latest('id')->first())->discount_code->toBe('SUMMER26')->discount_cents->toBe(2980);
});

it('does not sell workshops online, nor single courses without a published course', function () {
    $this->get('/checkout/workshop')->assertNotFound();
    $this->get('/checkout/single')->assertNotFound();
    $draft = Course::factory()->create(['status' => CourseStatus::Draft]);
    $this->get('/checkout/single?course='.$draft->slug)->assertNotFound();
});

/** The whole chain: form -> pay -> access + invoice + mail + event. */
it('fulfils a paid order in one go', function () {
    Event::fake([OrderPaid::class]);
    fillCheckout(Livewire::test(Checkout::class, ['product' => $this->yearly]))->call('submit');
    $order = Order::latest('id')->firstOrFail();
    $payUrl = app(PaymentGateway::class)->checkoutUrl($order);

    $this->get($payUrl)->assertOk()->assertSee('Demo payment');
    $confirm = URL::temporarySignedRoute('checkout.pay.confirm', now()->addHour(), ['order' => $order]);
    $this->post($confirm)->assertRedirectContains('/checkout/orders/'.$order->id.'/done');

    $order->refresh();
    $subscription = Subscription::where('customer_id', $order->customer_id)->firstOrFail();
    $invoice = Invoice::where('order_id', $order->id)->firstOrFail();

    expect($order->status)->toBe(OrderStatus::Paid)
        ->and($order->payment_reference)->toStartWith('fake_')
        ->and($subscription->ends_on->toDateString())->toBe(today()->addYear()->subDay()->toDateString())
        ->and($invoice->status)->toBe(InvoiceStatus::Paid)
        ->and($invoice->total_cents)->toBe(18029);

    Mail::assertSent(OrderConfirmed::class, fn (OrderConfirmed $mail) => $mail->hasTo('new.buyer@fixture.test')
        && $mail->setPasswordUrl !== null && str_contains($mail->setPasswordUrl, '/reset-password/')
        && count($mail->attachments()) === 1);
    Event::assertDispatched(OrderPaid::class, fn (OrderPaid $e) => $e->order->is($order) && $e->invoice?->is($invoice));

    // A second confirmation (a retried webhook, a double click) changes nothing.
    $this->post($confirm);
    expect(Invoice::where('order_id', $order->id)->count())->toBe(1)
        ->and($subscription->fresh()->ends_on->toDateString())->toBe(today()->addYear()->subDay()->toDateString());
    Mail::assertSentCount(1);
});

it('refuses payment pages without a valid signature', function () {
    $order = Order::factory()->create(['product_id' => $this->yearly->id]);

    $this->get("/checkout/orders/{$order->id}/pay")->assertForbidden();
    $this->post("/checkout/orders/{$order->id}/pay")->assertForbidden();
    $this->get("/checkout/orders/{$order->id}/done")->assertForbidden();
});

it('extends a running subscription from its end date when the customer renews early', function () {
    $user = User::factory()->create()->assignRole(Role::Customer->value);
    $customer = Customer::factory()->create(['user_id' => $user->id, 'email' => $user->email]);
    $current = Subscription::factory()->create(['customer_id' => $customer->id, 'product_id' => $this->yearly->id, 'status' => 'active', 'starts_on' => today()->subMonths(11), 'ends_on' => today()->addMonth()]);
    $order = Order::factory()->create(['customer_id' => $customer->id, 'product_id' => $this->yearly->id]);

    app(FulfilOrder::class)->markPaid($order, 'fake_renewal');

    expect(Subscription::where('customer_id', $customer->id)->count())->toBe(1)
        ->and($current->fresh()->ends_on->toDateString())->toBe(today()->addMonth()->addYear()->toDateString());
});

it('makes the buyer of a team licence its owner, with 5 seats', function () {
    $team = Product::where('code', 'team')->firstOrFail();
    $user = User::factory()->create();
    $customer = Customer::factory()->create(['user_id' => $user->id, 'email' => $user->email]);

    app(FulfilOrder::class)->markPaid(Order::factory()->create(['customer_id' => $customer->id, 'product_id' => $team->id, 'price_excl_cents' => 59900]), 'fake_team');

    expect($user->fresh()->hasRole(Role::TeamOwner->value))->toBeTrue()
        ->and(Subscription::where('customer_id', $customer->id)->value('seats'))->toBe(5);
});

it('opens a single course for life', function () {
    $course = Course::factory()->create(['status' => CourseStatus::Published, 'single_price_cents' => 4900]);
    $single = Product::where('code', 'single')->firstOrFail();

    $component = fillCheckout(Livewire::withQueryParams(['course' => $course->slug])->test(Checkout::class, ['product' => $single]))
        ->assertSee('€ 49,00');
    $component->call('submit');

    $order = Order::latest('id')->firstOrFail();
    expect($order->price_excl_cents)->toBe(4900)->and($order->course_id)->toBe($course->id);

    app(FulfilOrder::class)->markPaid($order, 'fake_single');
    expect(CoursePurchase::where('customer_id', $order->customer_id)->where('course_id', $course->id)->exists())->toBeTrue()
        ->and(Subscription::where('customer_id', $order->customer_id)->exists())->toBeFalse();
});

it('stops a connection that places more than ten orders in ten minutes', function () {
    foreach (range(1, 10) as $i) {
        fillCheckout(Livewire::test(Checkout::class, ['product' => $this->yearly]), ['email' => "buyer{$i}@fixture.test"])->call('submit')->assertSet('error', '');
    }

    fillCheckout(Livewire::test(Checkout::class, ['product' => $this->yearly]), ['email' => 'buyer11@fixture.test'])->call('submit')
        ->assertSee('Too many orders from your connection');

    expect(Order::count())->toBe(10);
});
