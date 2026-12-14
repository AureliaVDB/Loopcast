<?php

namespace App\Services\Privacy;

use App\Models\CoursePurchase;
use App\Models\HelpQuestion;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Models\SubscriptionSeat;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Models\VideoProgress;

/**
 * GDPR right of access (article 15): everything the platform keeps about one person, as JSON.
 *
 * Left out on purpose: password hashes and tokens (not information about the person, and a
 * risk if the file leaks). Staff remarks on orders are included: they are about the customer.
 */
final class DataExport
{
    /** @return array<string, mixed> */
    public function for(User $user): array
    {
        $customer = $user->customer;
        $invoiceIds = $customer ? Invoice::where('customer_id', $customer->id)->pluck('id') : collect();

        return [
            'exported_at' => now()->toIso8601String(),
            'controller' => 'LoopCasts BV, Fietsstraat 12 bus 2, 9000 Gent, BE 0712.345.678',
            'login' => [
                'email' => $user->email,
                'name' => $user->name,
                'created_at' => $user->created_at?->toIso8601String(),
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'roles' => $user->getRoleNames()->all(),
            ],
            'customer' => $customer?->only(['email', 'name', 'company', 'vat_number', 'vat_valid', 'country_code', 'street', 'postal_code', 'city', 'po_number', 'created_at']),
            'orders' => $customer ? Order::where('customer_id', $customer->id)->with('product:id,name')->orderBy('ordered_at')->get()
                ->map(fn (Order $o) => [
                    'ordered_at' => $o->ordered_at->toIso8601String(), 'product' => $o->product->name, 'status' => $o->status->value,
                    'price_excl_cents' => $o->price_excl_cents, 'discount_code' => $o->discount_code, 'total_cents' => $o->total_cents,
                    'paid_at' => $o->paid_at?->toIso8601String(), 'remark' => $o->remark,
                ])->all() : [],
            'subscriptions' => $customer ? Subscription::where('customer_id', $customer->id)->with('product:id,name')->get()
                ->map(fn (Subscription $s) => [
                    'product' => $s->product->name, 'status' => $s->status->value, 'starts_on' => $s->starts_on->toDateString(),
                    'ends_on' => $s->ends_on?->toDateString(), 'seats' => $s->seats,
                ])->all() : [],
            'team_seats_held' => SubscriptionSeat::where('user_id', $user->id)->orWhere('email', $user->email)->get(['email', 'name', 'added_on', 'removed_on'])->toArray(),
            'course_purchases' => $customer ? CoursePurchase::where('customer_id', $customer->id)->with('course:id,title')->get()
                ->map(fn (CoursePurchase $p) => ['course' => $p->course->title, 'bought_at' => $p->created_at?->toIso8601String()])->all() : [],
            'invoices' => Invoice::whereIn('id', $invoiceIds)->orderBy('issued_on')->get([
                'number', 'type', 'issued_on', 'due_on', 'status', 'vat_scheme', 'amount_excl_cents', 'vat_cents', 'total_cents',
                'billing_name', 'billing_company', 'billing_vat_number', 'billing_address', 'billing_country', 'po_number',
            ])->toArray(),
            'payments' => Payment::whereIn('invoice_id', $invoiceIds)->orderBy('booked_on')->get([
                'booked_on', 'amount_cents', 'counterparty_name', 'counterparty_iban', 'message',
            ])->toArray(),
            'viewing_progress' => VideoProgress::where('user_id', $user->id)->with('video:id,title')->get()
                ->map(fn (VideoProgress $p) => ['video' => $p->video->title, 'position_seconds' => $p->position_seconds, 'completed_at' => $p->completed_at?->toIso8601String()])->all(),
            'support_tickets' => $this->tickets($user->email, $customer?->id),
            'assistant_questions' => HelpQuestion::where('user_id', $user->id)->orderBy('id')->get(['question', 'topic', 'answer', 'course_slugs', 'created_at'])->toArray(),
            'newsletter' => Subscriber::findByEmail($user->email)?->only([
                'email', 'first_name', 'status', 'source', 'consent_at', 'consent_note', 'legacy_added_on', 'confirm_sent_at', 'created_at',
            ]),
            'retention' => 'Invoices and the payments that settle them are kept for 7 years (Belgian accounting law), also after an account is deleted.',
        ];
    }

    /**
     * Every ticket and its messages, internal notes included (they are about the person).
     * Staff are shown as "LoopCasts staff", not by name.
     *
     * @return list<array<string, mixed>>
     */
    private function tickets(string $email, ?int $customerId): array
    {
        return Ticket::query()
            ->where(fn ($query) => $query->where('requester_email', $email)->when($customerId, fn ($query) => $query->orWhere('customer_id', $customerId)))
            ->with('messages')->orderBy('received_at')->get()
            ->map(fn (Ticket $t) => [
                'ticket' => $t->reference, 'subject' => $t->subject, 'category' => $t->category->value, 'status' => $t->status->value,
                'received_at' => $t->received_at->toIso8601String(), 'closed_at' => $t->closed_at?->toIso8601String(),
                'messages' => $t->messages->map(fn (TicketMessage $m) => [
                    'type' => $m->direction->value, 'sent_at' => $m->sent_at->toIso8601String(),
                    'from' => $m->author_id !== null ? 'LoopCasts staff' : $m->from_email, 'subject' => $m->subject, 'text' => $m->body,
                ])->all(),
            ])->values()->all();
    }
}
