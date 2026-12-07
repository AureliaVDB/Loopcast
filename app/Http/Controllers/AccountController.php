<?php

namespace App\Http\Controllers;

use App\Enums\DataRequestStatus;
use App\Enums\DataRequestType;
use App\Enums\InvoiceType;
use App\Enums\ProductType;
use App\Models\CoursePurchase;
use App\Models\DataRequest;
use App\Models\Invoice;
use App\Models\Subscription;
use App\Models\User;
use App\Models\VideoProgress;
use App\Services\Access\Access;
use App\Services\Invoicing\InvoicePdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** "My account": what I can watch until when, my invoices, my details, my team seats. */
class AccountController extends Controller
{
    public function show(Request $request, Access $access): View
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
            'erasurePending' => DataRequest::where('user_id', $user->id)->where('type', DataRequestType::Erasure)
                ->where('status', DataRequestStatus::Open)->exists(),
        ]);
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
