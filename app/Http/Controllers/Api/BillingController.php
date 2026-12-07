<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BillingNotice;
use App\Models\Invoice;
use App\Services\Billing\BillingRun;
use App\Services\Billing\NoticeComposer;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/**
 * n8n workflow 2 (renewals and reminders):
 *   POST /api/billing/run                  billing:run    the daily round: invoices, reminders, expiry
 *   GET  /api/billing/notices              notices:read   the mails to send, ready to go
 *   POST /api/billing/notices/{id}/sent    notices:write  "sent", so it is never sent twice
 *   GET  /api/billing/overdue              billing:read   finance's weekly list (no customer contact data)
 */
class BillingController extends Controller
{
    public function run(BillingRun $billing): JsonResponse
    {
        return response()->json(['date' => today()->toDateString(), 'done' => $billing->run()]);
    }

    public function notices(NoticeComposer $composer): JsonResponse
    {
        $notices = BillingNotice::where('status', BillingNotice::PENDING)
            ->with('invoice.customer', 'invoice.order.product', 'invoice.order.renewedSubscription')
            ->orderBy('id')->limit(100)->get();

        $ready = [];
        foreach ($notices as $notice) {
            $mail = $composer->compose($notice);
            if ($mail === null) {
                $notice->update(['status' => BillingNotice::SKIPPED, 'skip_reason' => 'customer erased']);

                continue;
            }
            $ready[] = ['id' => $notice->id, 'type' => $notice->type->value, 'invoice' => $notice->invoice->number, 'mail' => $mail];
        }

        return response()->json(['data' => $ready]);
    }

    public function sent(BillingNotice $notice): JsonResponse
    {
        if ($notice->status === BillingNotice::PENDING) {
            $notice->update(['status' => BillingNotice::SENT, 'sent_at' => now()]);
        }

        return response()->json(['id' => $notice->id, 'status' => $notice->status]);
    }

    public function overdue(BillingRun $billing): JsonResponse
    {
        $today = CarbonImmutable::today();
        $invoices = $billing->longOverdue($today);
        $lines = $invoices->map(fn (Invoice $i) => [
            'number' => $i->number,
            'total_cents' => $i->total_cents,
            'days_overdue' => (int) $i->due_on->diffInDays($today),
            'old_register' => $i->is_legacy,
        ])->values();

        $text = $invoices->isEmpty()
            ? 'Nothing is 30 days or more overdue. Have a good weekend!'
            : "Unpaid for 30 days or more ({$invoices->count()} invoices, € ".number_format($invoices->sum('total_cents') / 100, 2, ',', '.')."):\n\n"
                .$lines->map(fn (array $l) => "- {$l['number']}: € ".number_format($l['total_cents'] / 100, 2, ',', '.').", {$l['days_overdue']} days".($l['old_register'] ? ' (old register: check the bank first)' : ''))->join("\n")
                ."\n\nThe customers already got two reminders (except old-register invoices). Follow up personally, or credit the invoice:\n"
                .url('/admin/invoices');

        return response()->json([
            'count' => $invoices->count(),
            'total_cents' => (int) $invoices->sum('total_cents'),
            'invoices' => $lines,
            'mail' => ['subject' => "Overdue invoices: {$invoices->count()}", 'text' => $text],
        ]);
    }
}
