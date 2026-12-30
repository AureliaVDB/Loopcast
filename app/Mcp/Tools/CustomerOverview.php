<?php

namespace App\Mcp\Tools;

use App\Enums\InvoiceStatus;
use App\Enums\TicketStatus;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Everything needed to answer "did this customer pay?" or "does this customer have access?": plans with their end dates, the latest invoices with status and due date, the latest payments, and the number of open support tickets. Get the id from find_customer first.')]
class CustomerOverview extends StaffTool
{
    protected string $name = 'customer_overview';

    protected function allowed(User $user): bool
    {
        return $user->can('viewAny', Customer::class);
    }

    protected function answer(Request $request, User $user): Response
    {
        $id = (int) $request->validate(['customer_id' => ['required', 'integer', 'min:1']])['customer_id'];
        $customer = Customer::with(['subscriptions.product:id,name'])->find($id);
        if ($customer === null) {
            return Response::error("No customer with id {$id}. Use find_customer to look up the id.");
        }

        $overview = [
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'company' => $customer->company,
                'email' => self::maskEmail($customer->email),
                'country' => $customer->country_code,
            ],
            'plans' => $customer->subscriptions->sortByDesc('starts_on')->values()->map(fn ($s) => [
                'plan_id' => $s->id,
                'product' => $s->product->name,
                'status' => $s->status->value,
                'starts_on' => $s->starts_on->toDateString(),
                'ends_on' => $s->ends_on?->toDateString(),
                'renews' => $s->renews,
            ])->all(),
        ];

        // Support sees invoices too (invoices.view); content and marketing never get here (no customers.view).
        if ($user->can('viewAny', Invoice::class)) {
            $invoices = Invoice::where('customer_id', $customer->id)->orderByDesc('issued_on')->orderByDesc('id')->limit(10)->get();
            $overview['invoices'] = $invoices->map(fn (Invoice $i) => [
                'number' => $i->number,
                'type' => $i->type->value,
                'issued_on' => $i->issued_on->toDateString(),
                'due_on' => $i->due_on->toDateString(),
                'total_eur' => $i->total_cents / 100,
                'status' => $i->status->getLabel(),
                'paid_on' => $i->paid_at?->toDateString(),
                'days_overdue' => in_array($i->status, [InvoiceStatus::Open, InvoiceStatus::PartiallyPaid], true) && $i->due_on->isPast()
                    ? (int) $i->due_on->diffInDays(today()) : 0,
            ])->all();
            $overview['latest_payments'] = Payment::with('invoice:id,number')
                ->whereIn('invoice_id', Invoice::where('customer_id', $customer->id)->select('id'))
                ->orderByDesc('booked_on')->limit(5)->get()
                ->map(fn (Payment $p) => [
                    'booked_on' => $p->booked_on->toDateString(),
                    'amount_eur' => $p->amount_cents / 100,
                    'invoice' => $p->invoice?->number,
                    'match' => $p->match_status->value,
                ])->all();
        }

        if ($user->can('viewAny', Ticket::class)) {
            $overview['open_tickets'] = Ticket::where('customer_id', $customer->id)->where('status', '!=', TicketStatus::Closed)->count();
        }

        return Response::json($overview);
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'customer_id' => $schema->integer()->description('The id from find_customer.')->min(1)->required(),
        ];
    }
}
