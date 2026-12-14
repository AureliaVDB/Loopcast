<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\Orders\FulfilOrder;
use App\Services\Payments\OrderAmount;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Exception\UnexpectedValueException;
use Stripe\StripeObject;
use Stripe\Webhook;

/**
 * Stripe tells the platform that a Checkout Session was paid. Only a correctly signed message
 * (STRIPE_WEBHOOK_SECRET) is believed. Marking the order paid is idempotent, so a retried webhook
 * still gives one invoice. Anything unexpected answers 200 with a reason, so Stripe stops
 * retrying, and is reported for finance.
 */
class StripeWebhookController extends Controller
{
    /** Bancontact and cards are paid at once; slower methods (SEPA) send the second event later. */
    private const PAID_EVENTS = ['checkout.session.completed', 'checkout.session.async_payment_succeeded'];

    public function __invoke(Request $request, FulfilOrder $fulfil, OrderAmount $amount): Response
    {
        abort_unless(config('loopcast.payment_driver') === 'stripe', 404);

        $secret = (string) config('services.stripe.webhook_secret');
        if ($secret === '') {
            Log::error('Stripe webhook received, but STRIPE_WEBHOOK_SECRET is not set');

            return response('Not configured', 503);   // Stripe retries for up to 3 days
        }

        try {
            $event = Webhook::constructEvent($request->getContent(), (string) $request->header('Stripe-Signature'), $secret);
        } catch (SignatureVerificationException|UnexpectedValueException) {
            Log::warning('Stripe webhook refused: wrong signature or body', ['ip' => $request->ip()]);

            return response('Invalid signature', 400);
        }

        if (! in_array($event->type, self::PAID_EVENTS, true)) {
            return response('Ignored', 200);
        }

        /** @var StripeObject $session */
        $session = $event->data['object'];
        if ($session['payment_status'] !== 'paid') {
            return response('Not paid yet', 200);
        }

        $orderId = (int) ($session['metadata']['order_id'] ?? 0);
        $order = Order::find($orderId);
        if ($order === null) {
            report(new RuntimeException("Stripe session {$session['id']} is paid, but order {$orderId} does not exist."));

            return response('Unknown order', 200);
        }

        $expected = $amount->totalCents($order);
        if ((int) $session['amount_total'] !== $expected || $session['currency'] !== 'eur') {
            report(new RuntimeException("Stripe session {$session['id']} paid {$session['amount_total']} {$session['currency']} for order {$order->id}, expected {$expected} eur: not fulfilled."));

            return response('Amount does not match', 200);
        }

        try {
            $fulfil->markPaid($order, (string) $session['id']);
        } catch (DomainException $e) {
            report(new RuntimeException("Stripe session {$session['id']} is paid, but order {$order->id} cannot be fulfilled: {$e->getMessage()}"));

            return response('Order cannot be paid', 200);
        }

        return response('OK', 200);
    }
}
