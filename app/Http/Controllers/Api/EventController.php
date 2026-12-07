<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AutomationEvent;
use App\Models\Order;
use App\Services\Privacy\Anonymiser;
use Illuminate\Http\JsonResponse;

/**
 * n8n fetches the details of an event it was told about. The data is built now, from the
 * current records: an erased customer gives "customer": null, so no mail goes out.
 * Only what the workflow needs: first name and e-mail, not the address or VAT number.
 */
class EventController extends Controller
{
    public function show(AutomationEvent $event): JsonResponse
    {
        $data = match ($event->type) {
            'order.paid' => $event->subject instanceof Order ? $this->orderPaid($event->subject) : null,
            default => null,
        };

        if ($data === null) {
            return response()->json(['message' => 'The subject of this event no longer exists.'], 410);
        }

        return response()->json([
            'uuid' => $event->uuid,
            'type' => $event->type,
            'occurred_at' => $event->created_at->toIso8601String(),
            'data' => $data,
        ]);
    }

    /** @return array<string, mixed> */
    private function orderPaid(Order $order): array
    {
        $order->loadMissing(['customer', 'product', 'course', 'invoices']);
        $customer = $order->customer;
        $erased = str_ends_with($customer->email, Anonymiser::ERASED_DOMAIN);
        $invoice = $order->invoices->sortByDesc('id')->first();

        return [
            'order_id' => $order->id,
            'product' => ['code' => $order->product->code, 'name' => $order->product->name, 'type' => $order->product->type->value],
            'course' => $order->course ? ['title' => $order->course->title, 'url' => route('courses.show', $order->course)] : null,
            'total_cents' => $order->total_cents,
            'currency' => 'EUR',
            'country_code' => $customer->country_code,
            'is_company' => $customer->company !== null,
            'is_renewal' => $order->renews_subscription_id !== null,   // workflow 1 welcomes new customers only
            'invoice_number' => $invoice?->number,
            'customer' => $erased ? null : [
                'first_name' => $customer->name !== null ? strtok($customer->name, ' ') : null,
                'email' => $customer->email,
            ],
            'links' => ['account' => route('account'), 'courses' => route('courses.index')],
        ];
    }
}
