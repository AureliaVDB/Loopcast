<?php

namespace App\Services\Payments;

use App\Models\Order;
use DomainException;
use Illuminate\Support\Facades\URL;

/**
 * PAYMENT_DRIVER=stripe: the buyer pays on Stripe's own Checkout page (card, Bancontact, ...).
 * Stripe only takes the money: Laravel sets the amount (VAT included), numbers the invoice and
 * grants access. The order is marked paid by the signed webhook, never by the browser coming back.
 */
final class StripePaymentGateway implements PaymentGateway
{
    public function __construct(private readonly StripeCheckout $stripe, private readonly OrderAmount $amount) {}

    public function checkoutUrl(Order $order): string
    {
        $order->loadMissing(['product', 'course', 'customer']);

        $total = $this->amount->totalCents($order);
        if ($total <= 0) {
            throw new DomainException('This order has nothing to pay.');
        }

        $session = $this->stripe->createSession([
            'mode' => 'payment',
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => 'eur',
                    'unit_amount' => $total,
                    'product_data' => ['name' => $order->product->name.($order->course ? ': '.$order->course->title : '')],
                ],
            ]],
            // Minimal data for Stripe: the e-mail for its receipt and our order id, nothing else.
            'customer_email' => $order->customer->email,
            'client_reference_id' => (string) $order->id,
            'metadata' => ['order_id' => (string) $order->id],
            'success_url' => URL::temporarySignedRoute('checkout.done', now()->addDay(), ['order' => $order]),
            'cancel_url' => route('pricing'),
            'expires_at' => now()->addMinutes(30)->getTimestamp(),
        ]);

        return $session['url'];
    }
}
