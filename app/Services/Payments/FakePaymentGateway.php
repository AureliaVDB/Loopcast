<?php

namespace App\Services\Payments;

use App\Models\Order;
use Illuminate\Support\Facades\URL;

/** Offline demo payment: a signed, one-hour link to a page with a "Pay now" button. No money moves. */
final class FakePaymentGateway implements PaymentGateway
{
    public function checkoutUrl(Order $order): string
    {
        return URL::temporarySignedRoute('checkout.pay', now()->addHour(), ['order' => $order]);
    }
}
