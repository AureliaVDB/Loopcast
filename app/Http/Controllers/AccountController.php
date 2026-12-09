<?php

namespace App\Http\Controllers;

use App\Enums\DataRequestStatus;
use App\Enums\DataRequestType;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\OrderStatus;
use App\Enums\ProductType;
use App\Enums\SubscriptionStatus;
use App\Models\CoursePurchase;
use App\Models\DataRequest;
use App\Models\Invoice;
use App\Models\Subscription;
use App\Models\User;
use App\Models\VideoProgress;
use App\Services\Access\Access;
use App\Services\Invoicing\InvoicePdf;
use App\Services\Newsletter\SubscriberList;
use App\Services\Payments\PaymentGateway;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** "My account": what I can watch until when, my invoices, my details, my team seats. */
class AccountController extends Controller
{
    public function show(Request $request, Access $access, SubscriberList $newsletter): View
    {
        /** @var User $user */
        $user = $request->user();
        $customer = $user->customer;

        return view('account.show', [
            'user' => $user,
            'customer' => $customer,
            'subscriptions' => $access->activeSubscriptions($user),
            'history' => $customer ? Subscription::where('customer_id', $customer->id)->with('product')->orderByDesc('starts_on')->get() : collect(),
            'purchases' => $customer ? CoursePurchase::where('customer_id', $customer->id)->with('course')->get() : collect(),
            'invoices' => $customer ? Invoice::where('customer_id', $customer->id)->orderByDesc('issued_on')->orderByDesc('id')->get() : collect(),
            'teamLicences' => $customer
                ? Access::valid(Subscription::query())->where('customer_id', $customer->id)
                    ->whereHas('product', fn ($q) => $q->where('type', ProductType::Team))->get()
                : collect(),
            // the last few videos started but not finished, newest first
            'continue' => VideoProgress::where('user_id', $user->id)->whereNull('completed_at')->where('position_seconds', '>', 0)
                ->with('video.course')->latest('updated_at')->limit(3)->get()
                ->filter(fn (VideoProgress $p) => $access->canWatch($user, $p->video->course)),
            'newsletter' => $newsletter->isSubscribed($user),
            'erasurePending' => DataRequest::where('user_id', $user->id)->where('type', DataRequestType::Erasure)
                ->where('status', DataRequestStatus::Open)->exists(),
        ]);
    }

    /** "Pay online" for an open invoice: a fresh payment link for its order (never one from a mail). */
    public function payInvoice(Request $request, Invoice $invoice, PaymentGateway $gateway): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->customer !== null && $invoice->customer_id === $user->customer->id, 404);

        $order = $invoice->order;
        if ($invoice->status !== InvoiceStatus::Open || $invoice->is_legacy || $order === null
            || ! in_array($order->status, [OrderStatus::Pending, OrderStatus::AwaitingPayment], true)) {
            return redirect()->route('account')->with('status', "Invoice {$invoice->number} cannot be paid online. Use the bank transfer details, or reply to our mail.");
        }

        return redirect()->away($gateway->checkoutUrl($order));
    }

    /**
     * Stop or resume the renewal of my own plan. Stopping keeps access until the end date; an
     * open renewal invoice is credited in the next billing round. Seat holders cannot do this.
     */
    public function renewal(Request $request, Subscription $subscription): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->customer !== null && $subscription->customer_id === $user->customer->id, 404);
        abort_unless(in_array($subscription->status, [SubscriptionStatus::Active, SubscriptionStatus::Expired], true), 404);

        $renews = $request->boolean('renews');
        $subscription->update(['renews' => $renews]);

        return redirect()->route('account')->with('status', $renews
            ? 'Your plan renews automatically again.'
            : "Renewal stopped. You keep access until {$subscription->ends_on?->format('d/m/Y')}.");
    }

    /** Only the customer's own platform invoices. Old invoices were made in Word: ask support for a copy. */
    public function invoicePdf(Request $request, Invoice $invoice, InvoicePdf $pdf): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->customer !== null && $invoice->customer_id === $user->customer->id, 404);
        abort_if($invoice->is_legacy, 404);

        $disk = Storage::disk(InvoicePdf::DISK);
        if ($invoice->pdf_path === null || ! $disk->exists($invoice->pdf_path)) {
            $pdf->render($invoice);
        }

        $label = $invoice->type === InvoiceType::CreditNote ? 'credit-note' : 'invoice';

        return $disk->download((string) $invoice->pdf_path, "loopcasts-{$label}-{$invoice->number}.pdf");
    }
}
