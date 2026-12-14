<?php

namespace App\Services\Payments;

use InvalidArgumentException;
use Stripe\StripeClient;

/** Creates Checkout Sessions through Stripe's PHP SDK, with STRIPE_SECRET from .env. */
final class StripeSdkCheckout implements StripeCheckout
{
    private readonly StripeClient $client;

    public function __construct(string $secret, string $environment)
    {
        if ($secret === '') {
            throw new InvalidArgumentException('PAYMENT_DRIVER=stripe needs STRIPE_SECRET in .env (a sk_test_ key from the Stripe dashboard).');
        }
        // A live key outside production would take real money from a test order.
        if (! str_starts_with($secret, 'sk_test_') && $environment !== 'production') {
            throw new InvalidArgumentException('Only a Stripe test key (sk_test_) is allowed outside production.');
        }

        $this->client = new StripeClient($secret);
    }

    public function createSession(array $params): array
    {
        $session = $this->client->checkout->sessions->create($params);

        return ['id' => (string) $session->id, 'url' => (string) $session->url];
    }
}
