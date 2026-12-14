<?php

namespace App\Services\Payments;

use App\Models\Order;

/**
 * Where the buyer goes to pay. PAYMENT_DRIVER=fake (default): a demo page with a "Pay now" button.
 * PAYMENT_DRIVER=stripe: Stripe's Checkout page; the signed webhook marks the order paid.
 */
interface PaymentGateway
{
    public function checkoutUrl(Order $order): string;
}
