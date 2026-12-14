<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Services\Vat\VatCalculator;

/**
 * What the customer pays for an order, VAT included, in cents. The same calculation as the
 * invoice (InvoiceIssuer), so the amount charged online always equals the invoice total.
 */
final class OrderAmount
{
    public function __construct(private readonly VatCalculator $vat) {}

    public function totalCents(Order $order): int
    {
        // An invoice issued before the payment (a renewal) already fixed the total.
        if ($order->total_cents !== null) {
            return $order->total_cents;
        }

        $excl = $order->price_excl_cents - $order->discount_cents;

        return $excl + $this->vat->decide($order->customer)->vatCents($excl);
    }
}
