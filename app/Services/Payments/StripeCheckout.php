<?php

namespace App\Services\Payments;

/**
 * The one Stripe call the platform makes: create a Checkout Session. Behind an interface so the
 * tests run offline with a fake (no network, no key).
 */
interface StripeCheckout
{
    /**
     * @param  array<string, mixed>  $params  Stripe's Checkout Session parameters
     * @return array{id: string, url: string}
     */
    public function createSession(array $params): array;
}
