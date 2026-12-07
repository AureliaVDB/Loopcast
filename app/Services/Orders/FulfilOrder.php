<?php

namespace App\Services\Orders;

use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\ProductType;
use App\Enums\Role;
use App\Enums\SubscriptionStatus;
use App\Events\OrderPaid;
use App\Mail\OrderConfirmed;
use App\Models\CoursePurchase;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Access\Access;
use App\Services\Automation\Outbox;
use App\Services\Invoicing\InvoiceIssuer;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Throwable;

/**
 * A paid order becomes access, an invoice and a welcome mail, in one step.
 * This replaces "paid, where is my login?" (15% of all support mail): the login works the
 * moment the payment is confirmed, instead of after the Friday payment check.
 *
 * Safe to call twice (a payment provider retries its webhook): the second call changes nothing.
 */
final class FulfilOrder
{
    public function __construct(private readonly InvoiceIssuer $invoices, private readonly Outbox $outbox) {}

    public function markPaid(Order $order, string $paymentReference): Order
    {
        $alreadyPaid = false;

        $order = DB::transaction(function () use ($order, $paymentReference, &$alreadyPaid) {
            /** @var Order $order */
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($order->status === OrderStatus::Paid) {
                $alreadyPaid = true;

                return $order;
            }
            if ($order->status === OrderStatus::Cancelled) {
                throw new DomainException('A cancelled order cannot be paid.');
            }

            $order->update(['status' => OrderStatus::Paid, 'paid_at' => now(), 'payment_reference' => $paymentReference]);
            $this->grantAccess($order);
            // In the same transaction (the outbox pattern): if the payment is saved, the event
            // for n8n is too. It is sent after the response, and retried until n8n has it.
            $this->outbox->record('order.paid', $order);

            return $order;
        });

        if ($alreadyPaid) {
            return $order;
        }

        // After the commit: access is granted even if the invoice PDF or the mail fails.
        $invoice = $this->issueInvoice($order);
        $this->sendConfirmation($order, $invoice);
        OrderPaid::dispatch($order, $invoice);

        return $order;
    }

    private function grantAccess(Order $order): void
    {
        $customer = $order->customer;
        $user = $customer->user;
        $user?->assignRole(Role::Customer->value);

        if ($order->renews_subscription_id !== null) {
            $this->renew($order);

            return;
        }

        match ($order->product->type) {
            ProductType::Monthly => $this->extend($order, months: 1),
            ProductType::Yearly => $this->extend($order, months: 12),
            ProductType::Team => $this->extend($order, months: 12, seats: $order->product->seats, user: $user),
            ProductType::Single => CoursePurchase::firstOrCreate(
                ['customer_id' => $customer->id, 'course_id' => $order->course_id],
                ['order_id' => $order->id],
            ),
            ProductType::Workshop => null,
        };
    }

    /**
     * A renewal (same product, still valid) continues where the current period ends, so paying
     * early never costs days. Otherwise a new period starts today.
     */
    private function extend(Order $order, int $months, int $seats = 1, ?User $user = null): void
    {
        $current = Access::valid(Subscription::query())
            ->where('customer_id', $order->customer_id)
            ->where('product_id', $order->product_id)
            ->orderByDesc('ends_on')
            ->lockForUpdate()
            ->first();

        if ($current !== null && $current->ends_on !== null) {
            $current->update([
                'ends_on' => CarbonImmutable::parse($current->ends_on)->addMonthsNoOverflow($months)->toDateString(),
                'order_id' => $order->id,
            ]);
        } else {
            $today = CarbonImmutable::today();
            Subscription::create([
                'customer_id' => $order->customer_id,
                'product_id' => $order->product_id,
                'order_id' => $order->id,
                'status' => SubscriptionStatus::Active,
                'starts_on' => $today->toDateString(),
                'ends_on' => $today->addMonthsNoOverflow($months)->subDay()->toDateString(),
                'seats' => $seats,
            ]);
        }

        if ($order->product->type === ProductType::Team) {
            $user?->assignRole(Role::TeamOwner->value);
        }
    }

    /**
     * A renewal order (made by the billing round) continues its own subscription up to the
     * period it was invoiced for: no days lost by paying early, none gained by paying late,
     * and an expired plan comes back. The grace period is over once it is paid.
     */
    private function renew(Order $order): void
    {
        /** @var Subscription $subscription */
        $subscription = Subscription::query()->whereKey($order->renews_subscription_id)->lockForUpdate()->firstOrFail();
        $periodEnd = CarbonImmutable::parse($order->period_ends_on ?? today());

        $subscription->update([
            'ends_on' => $subscription->ends_on !== null && $subscription->ends_on->greaterThan($periodEnd)
                ? $subscription->ends_on->toDateString()
                : $periodEnd->toDateString(),
            'grace_until' => null,
            'status' => $subscription->status === SubscriptionStatus::Expired ? SubscriptionStatus::Active : $subscription->status,
            'order_id' => $order->id,
        ]);

        if ($order->product->type === ProductType::Team) {
            $order->customer->user?->assignRole(Role::TeamOwner->value);
        }
    }

    private function issueInvoice(Order $order): ?Invoice
    {
        try {
            $invoice = $this->invoices->forOrder($order);
            // A renewal invoice was issued before the payment: paying the order online settles it.
            if ($invoice->status === InvoiceStatus::Open) {
                $invoice->update(['status' => InvoiceStatus::Paid, 'paid_at' => $order->paid_at ?? now()]);
            }

            return $invoice;
        } catch (Throwable $e) {
            report($e);   // the order is paid and access works; finance issues the invoice from the order page

            return null;
        }
    }

    private function sendConfirmation(Order $order, ?Invoice $invoice): void
    {
        $user = $order->customer->user;

        try {
            // A buyer without a password (new, or an old MD5 login) gets a link to set one.
            $setPasswordUrl = $user !== null && $user->password === null
                ? route('password.reset', ['token' => Password::broker()->createToken($user), 'email' => $user->email])
                : null;

            Mail::to($order->customer->email)->send(new OrderConfirmed($order, $invoice, $setPasswordUrl));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
