<?php

use App\Enums\InvoiceType;
use App\Enums\OrderStatus;
use App\Livewire\Checkout;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Services\Payments\StripeCheckout;
use App\Services\Payments\StripeSdkCheckout;
use Database\Seeders\ProductSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

// Stripe test mode, fully offline: a fake replaces the one Stripe API call, and the webhooks are
// signed here with the same HMAC scheme Stripe uses, so the real signature check runs.

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed([RoleSeeder::class, ProductSeeder::class]);
    config(['loopcast.payment_driver' => 'stripe', 'services.stripe.webhook_secret' => 'whsec_offline_test']);

    $this->stripe = new class implements StripeCheckout
    {
        /** @var array<int, array<string, mixed>> */
        public array $sessions = [];

        public function createSession(array $params): array
        {
            $this->sessions[] = $params;

            return ['id' => 'cs_test_'.count($this->sessions), 'url' => 'https://checkout.stripe.com/c/pay/cs_test_'.count($this->sessions)];
        }
    };
    app()->instance(StripeCheckout::class, $this->stripe);
});

function stripeOrder(): Order
{
    $component = Livewire::test(Checkout::class, ['product' => Product::where('code', 'yearly')->firstOrFail()]);
    foreach (['email' => 'stripe.buyer@fixture.test', 'name' => 'Sam Fixture', 'street' => 'Teststraat 3', 'postal_code' => '9000', 'city' => 'Gent', 'country_code' => 'BE'] as $field => $value) {
        $component->set($field, $value);
    }
    $component->call('submit')->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_1');

    return Order::latest('id')->firstOrFail();
}

/** @param array<string, mixed> $session */
function stripeWebhook(array $session, string $type = 'checkout.session.completed', string $secret = 'whsec_offline_test')
{
    $payload = json_encode([
        'id' => 'evt_test_'.uniqid(),
        'object' => 'event',
        'type' => $type,
        'data' => ['object' => ['object' => 'checkout.session', 'currency' => 'eur', 'payment_status' => 'paid', ...$session]],
    ], JSON_THROW_ON_ERROR);
    $time = time();
    $signature = 't='.$time.',v1='.hash_hmac('sha256', $time.'.'.$payload, $secret);

    return test()->call('POST', route('stripe.webhook'), server: ['HTTP_STRIPE_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json'], content: $payload);
}

function paidSession(Order $order, array $overrides = []): array
{
    return ['id' => 'cs_test_1', 'amount_total' => 18029, 'metadata' => ['order_id' => (string) $order->id], ...$overrides];
}

it('sends the buyer to Stripe for the amount with VAT, with only the e-mail and the order id', function () {
    $order = stripeOrder();

    $params = $this->stripe->sessions[0];
    expect($params['line_items'][0]['price_data']['unit_amount'])->toBe(18029)   // € 149 + 21% VAT
        ->and($params['line_items'][0]['price_data']['currency'])->toBe('eur')
        ->and($params['metadata'])->toBe(['order_id' => (string) $order->id])
        ->and($params['customer_email'])->toBe('stripe.buyer@fixture.test')
        ->and($params['success_url'])->toContain('/checkout/orders/'.$order->id.'/done')
        ->and(array_keys($params))->not->toContain('customer_details', 'shipping_address_collection')
        ->and($order->fresh()->status)->toBe(OrderStatus::Pending);   // coming back is not paying
});

it('marks the order paid from the signed webhook, once, even when Stripe sends it twice', function () {
    $order = stripeOrder();

    stripeWebhook(paidSession($order))->assertOk();
    stripeWebhook(paidSession($order))->assertOk();

    $order->refresh();
    expect($order->status)->toBe(OrderStatus::Paid)
        ->and($order->payment_reference)->toBe('cs_test_1')
        ->and($order->total_cents)->toBe(18029)
        ->and(Invoice::where('order_id', $order->id)->where('type', InvoiceType::Invoice)->count())->toBe(1);
});

it('refuses a webhook with a wrong signature', function () {
    $order = stripeOrder();

    stripeWebhook(paidSession($order), secret: 'whsec_someone_else')->assertStatus(400);

    expect($order->fresh()->status)->toBe(OrderStatus::Pending);
});

it('does not fulfil when the paid amount differs from the order', function () {
    $order = stripeOrder();

    stripeWebhook(paidSession($order, ['amount_total' => 100]))->assertOk()->assertSee('Amount does not match');

    expect($order->fresh()->status)->toBe(OrderStatus::Pending);
});

it('waits for the money on a session that is completed but not paid yet', function () {
    $order = stripeOrder();

    stripeWebhook(paidSession($order, ['payment_status' => 'unpaid']))->assertOk()->assertSee('Not paid yet');
    expect($order->fresh()->status)->toBe(OrderStatus::Pending);

    stripeWebhook(paidSession($order), 'checkout.session.async_payment_succeeded')->assertOk();
    expect($order->fresh()->status)->toBe(OrderStatus::Paid);
});

it('ignores other Stripe events', function () {
    $order = stripeOrder();

    stripeWebhook(paidSession($order), 'payment_intent.created')->assertOk()->assertSee('Ignored');

    expect($order->fresh()->status)->toBe(OrderStatus::Pending);
});

it('has no webhook with the fake driver, and asks for a retry while the secret is missing', function () {
    $order = stripeOrder();

    config(['services.stripe.webhook_secret' => '']);
    stripeWebhook(paidSession($order))->assertStatus(503);

    config(['loopcast.payment_driver' => 'fake']);
    stripeWebhook(paidSession($order))->assertNotFound();

    expect($order->fresh()->status)->toBe(OrderStatus::Pending);
});

it('shows "confirming" when the buyer is back before the webhook', function () {
    $order = stripeOrder();

    $this->get(URL::temporarySignedRoute('checkout.done', now()->addDay(), ['order' => $order]))
        ->assertOk()
        ->assertSee('we are confirming your payment')
        ->assertSee('http-equiv="refresh"', false);
});

it('needs a test key outside production', function () {
    expect(fn () => new StripeSdkCheckout('', 'local'))->toThrow(InvalidArgumentException::class, 'needs STRIPE_SECRET')
        ->and(fn () => new StripeSdkCheckout('sk_live_not_a_real_key', 'local'))->toThrow(InvalidArgumentException::class, 'test key')
        ->and(new StripeSdkCheckout('sk_test_not_a_real_key', 'local'))->toBeInstanceOf(StripeSdkCheckout::class);
});
