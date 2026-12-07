<?php

namespace App\Services\Payments;

use App\Models\Order;

/**
 * Where the buyer goes to pay. PAYMENT_DRIVER=fake (default): a demo page with a "Pay now" button.
 * A Mollie driver can implement the same interface later (needs a test key and `ddev share`).
 */
interface PaymentGateway
{
    public function checkoutUrl(Order $order): string;
}
