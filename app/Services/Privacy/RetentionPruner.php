<?php

namespace App\Services\Privacy;

use App\Enums\Role;
use App\Mail\InactiveAccountWarning;
use App\Models\AssistantAction;
use App\Models\AutomationEvent;
use App\Models\AutomationRun;
use App\Models\BankStatement;
use App\Models\BillingNotice;
use App\Models\Customer;
use App\Models\DataRequest;
use App\Models\HelpQuestion;
use App\Models\Invoice;
use App\Models\NewsletterDelivery;
use App\Models\Payment;
use App\Models\Subscriber;
use App\Models\Ticket;
use App\Services\Invoicing\InvoicePdf;
use App\Services\Newsletter\SubscriberList;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;

/**
 * GDPR storage limitation: personal data is kept only as long as there is a reason for it.
 * The periods are in the GDPR register (docs/security.md). Run nightly by privacy:prune.
 *
 * Not here (handled elsewhere): sessions (expire on their own), password-reset links
 * (auth:clear-resets), application logs (daily log files, LOG_DAILY_DAYS), n8n execution
 * data (EXECUTIONS_DATA_MAX_AGE in .ddev/docker-compose.n8n.yaml).
 */
final class RetentionPruner
{
    public const INACTIVE_YEARS = 3;

    public const WARNING_DAYS = 30;

    public const ACCOUNTING_YEARS = 7;

    public const AUDIT_YEARS = 2;

    public const REQUEST_YEARS = 5;

    public const TICKET_YEARS = 2;

    public function __construct(private Anonymiser $anonymiser) {}

    /** @return array<string, int> what was (or, in a dry run, would be) done */
    public function run(bool $dryRun = false, ?Carbon $now = null): array
    {
        $now ??= now();

        return [
            'customers_warned' => $this->warnInactive($now, $dryRun),
            'customers_erased' => $this->eraseInactive($now, $dryRun),
            'warnings_withdrawn' => $this->withdrawWarnings($now, $dryRun),
            'invoices_deleted' => $this->deleteOldInvoices($now, $dryRun),
            'audit_entries_deleted' => $this->deleteOldAuditEntries($now, $dryRun),
            'data_requests_deleted' => $this->deleteOldRequests($now, $dryRun),
            'automation_records_deleted' => $this->deleteOldAutomationRecords($now, $dryRun),
            'billing_mails_deleted' => $this->deleteOldBillingNotices($now, $dryRun),
            'bank_files_deleted' => $this->deleteStaleBankFiles($now, $dryRun),
            'bank_statements_deleted' => $this->deleteOldBankStatements($now, $dryRun),
            'tickets_deleted' => $this->deleteOldTickets($now, $dryRun),
            'assistant_questions_deleted' => $this->deleteOldHelpQuestions($now, $dryRun),
            'assistant_requests_deleted' => $this->deleteOldAssistantActions($now, $dryRun),
            'newsletter_addresses_expired' => $this->expireUnconfirmedSubscribers($now, $dryRun),
            'newsletter_deliveries_deleted' => $this->deleteOldNewsletterDeliveries($now, $dryRun),
        ];
    }

    /**
     * Customers with nothing that still needs their data: no plan that ran in the last 3 years
     * (or with an unknown end), no single-course purchase (lifetime access), no order and no
     * login in 3 years, not staff, not erased yet.
     *
     * @return Builder<Customer>
     */
    public function inactiveCustomers(Carbon $now): Builder
    {
        $cutoff = $now->copy()->subYears(self::INACTIVE_YEARS);

        return Customer::query()
            ->where('email', 'not like', '%'.Anonymiser::ERASED_DOMAIN)
            ->where('created_at', '<', $cutoff)
            ->whereDoesntHave('subscriptions', fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $cutoff))
            ->whereDoesntHave('coursePurchases')
            ->whereDoesntHave('orders', fn ($query) => $query->where('ordered_at', '>=', $cutoff))
            ->where(fn ($query) => $query->whereNull('user_id')->orWhereHas('user', fn ($query) => $query
                ->whereDoesntHave('roles', fn ($query) => $query->whereNotIn('name', [Role::Customer->value, Role::TeamOwner->value]))
                ->where(fn ($query) => $query->whereNull('last_login_at')->orWhere('last_login_at', '<', $cutoff))));
    }

    private function warnInactive(Carbon $now, bool $dryRun): int
    {
        $customers = $this->inactiveCustomers($now)->whereNull('retention_warned_at')->get();
        if (! $dryRun) {
            foreach ($customers as $customer) {
                Mail::to($customer->email)->send(new InactiveAccountWarning($now->copy()->addDays(self::WARNING_DAYS)));
                Customer::whereKey($customer->id)->update(['retention_warned_at' => $now]);   // quietly: not a staff change
            }
        }

        return $customers->count();
    }

    private function eraseInactive(Carbon $now, bool $dryRun): int
    {
        $customers = $this->inactiveCustomers($now)->where('retention_warned_at', '<=', $now->copy()->subDays(self::WARNING_DAYS))->get();
        if (! $dryRun) {
            $customers->each(fn (Customer $customer) => $this->anonymiser->eraseInactive($customer));
        }

        return $customers->count();
    }

    /** Warned, but they logged in or ordered since: start again from zero. */
    private function withdrawWarnings(Carbon $now, bool $dryRun): int
    {
        $query = Customer::query()->whereNotNull('retention_warned_at')
            ->whereNotIn('id', $this->inactiveCustomers($now)->select('customers.id'));

        return $dryRun ? $query->count() : $query->update(['retention_warned_at' => null]);
    }

    /** Invoices (and the payments that settle them) 7 years after the end of their year. */
    private function deleteOldInvoices(Carbon $now, bool $dryRun): int
    {
        $before = $now->copy()->subYears(self::ACCOUNTING_YEARS)->startOfYear();
        $invoices = Invoice::where('issued_on', '<', $before)
            // an old invoice corrected by a newer credit note waits until that credit note may go too
            ->whereNotIn('id', Invoice::whereNotNull('credits_invoice_id')->where('issued_on', '>=', $before)->select('credits_invoice_id'))
            ->get(['id', 'pdf_path']);
        if ($dryRun || $invoices->isEmpty()) {
            return $invoices->count();
        }

        DB::transaction(function () use ($invoices, $before) {
            $ids = $invoices->pluck('id');
            Payment::whereIn('invoice_id', $ids)->delete();
            Payment::whereNull('invoice_id')->where('booked_on', '<', $before)->delete();   // old unmatched bank lines
            Invoice::whereIn('id', $ids)->whereNotNull('credits_invoice_id')->delete();     // credit notes first (they point at invoices)
            Invoice::whereIn('id', $ids)->delete();
        });
        Storage::disk(InvoicePdf::DISK)->delete($invoices->pluck('pdf_path')->filter()->all());

        return $invoices->count();
    }

    /** The audit log: 2 years; entries about invoices and payments 7 years; erasure records 5 years. */
    private function deleteOldAuditEntries(Carbon $now, bool $dryRun): int
    {
        $query = Activity::query()->where(fn ($query) => $query
            ->where(fn ($query) => $query->where('created_at', '<', $now->copy()->subYears(self::AUDIT_YEARS))
                ->where(fn ($query) => $query->whereNull('subject_type')->orWhereNotIn('subject_type', [Invoice::class, Payment::class, DataRequest::class])))
            ->orWhere(fn ($query) => $query->where('created_at', '<', $now->copy()->subYears(self::REQUEST_YEARS))->where('subject_type', DataRequest::class))
            ->orWhere(fn ($query) => $query->where('created_at', '<', $now->copy()->subYears(self::ACCOUNTING_YEARS))->whereIn('subject_type', [Invoice::class, Payment::class])));

        return $dryRun ? $query->count() : (int) $query->delete();
    }

    /** Outbox events and n8n run reports, like the other logs: 1 year. */
    private function deleteOldAutomationRecords(Carbon $now, bool $dryRun): int
    {
        $before = $now->copy()->subYear();
        $runs = AutomationRun::where('created_at', '<', $before);
        $events = AutomationEvent::where('created_at', '<', $before)->where('status', '!=', 'pending');
        if ($dryRun) {
            return $runs->count() + $events->count();
        }

        return (int) $runs->delete() + (int) $events->delete();
    }

    /** Requests from the staff AI assistant: a year, like the other logs. The audit log keeps who approved what. */
    private function deleteOldAssistantActions(Carbon $now, bool $dryRun): int
    {
        $query = AssistantAction::where('created_at', '<', $now->copy()->subYear());

        return $dryRun ? $query->count() : (int) $query->delete();
    }

    /** Support tickets: 2 years after they were closed (long enough for "you told me last year..."). */
    private function deleteOldTickets(Carbon $now, bool $dryRun): int
    {
        $query = Ticket::where('status', 'closed')->where('closed_at', '<', $now->copy()->subYears(self::TICKET_YEARS));

        return $dryRun ? $query->count() : (int) $query->delete();
    }

    /** Questions to Ask LoopCasts: a year, enough to see what customers look for and improve the answers. */
    private function deleteOldHelpQuestions(Carbon $now, bool $dryRun): int
    {
        $query = HelpQuestion::where('created_at', '<', $now->copy()->subYear());

        return $dryRun ? $query->count() : (int) $query->delete();
    }

    /**
     * An uploaded bank file that was never imported (failed, or waiting) holds customer names and
     * account numbers: deleted after 30 days. An imported file is already deleted by the import.
     */
    private function deleteStaleBankFiles(Carbon $now, bool $dryRun): int
    {
        $stale = BankStatement::whereNotNull('path')->where('created_at', '<', $now->copy()->subDays(30))->get();
        if (! $dryRun) {
            foreach ($stale as $statement) {
                Storage::disk(BankStatement::DISK)->delete((string) $statement->path);
                $statement->update(['path' => null, 'status' => BankStatement::FAILED, 'error' => 'File deleted after 30 days without import. Upload it again.']);
            }
        }

        return $stale->count();
    }

    /** The upload log (counts only, no customer data): 1 year, like the other logs. The payments stay. */
    private function deleteOldBankStatements(Carbon $now, bool $dryRun): int
    {
        $query = BankStatement::whereNull('path')->where('created_at', '<', $now->copy()->subYear());

        return $dryRun ? $query->count() : (int) $query->delete();
    }

    /** The log of billing mails (sent, or not needed): 2 years, enough for "I never got a reminder". */
    private function deleteOldBillingNotices(Carbon $now, bool $dryRun): int
    {
        $query = BillingNotice::where('status', '!=', BillingNotice::PENDING)->where('created_at', '<', $now->copy()->subYears(self::TICKET_YEARS));

        return $dryRun ? $query->count() : (int) $query->delete();
    }

    /**
     * Newsletter addresses that never confirmed: a sign-up after 7 days, the old list 30 days after its
     * confirm mail. The address goes; only the hash stays, so a re-run of the import does not bring it back.
     */
    private function expireUnconfirmedSubscribers(Carbon $now, bool $dryRun): int
    {
        $query = Subscriber::where('status', Subscriber::PENDING)->where(fn ($q) => $q
            ->where(fn ($q) => $q->where('source', Subscriber::FROM_SIGNUP)
                ->where('confirm_sent_at', '<', $now->copy()->subDays((int) config('loopcast.newsletter.signup_confirm_days'))))
            ->orWhere(fn ($q) => $q->where('source', Subscriber::FROM_IMPORT_RECONFIRM)
                ->where('confirm_sent_at', '<', $now->copy()->subDays((int) config('loopcast.newsletter.reconfirm_days')))));

        if ($dryRun) {
            return $query->count();
        }
        $list = app(SubscriberList::class);
        $count = 0;
        foreach ($query->get() as $subscriber) {
            $list->unsubscribe($subscriber, 'not confirmed');
            $count++;
        }

        return $count;
    }

    /** Who got which newsletter: 1 year. The counts stay on the newsletter itself. */
    private function deleteOldNewsletterDeliveries(Carbon $now, bool $dryRun): int
    {
        $query = NewsletterDelivery::where('created_at', '<', $now->copy()->subYear());

        return $dryRun ? $query->count() : (int) $query->delete();
    }

    /** Handled GDPR requests are proof that requests were answered: 5 years. */
    private function deleteOldRequests(Carbon $now, bool $dryRun): int
    {
        $query = DataRequest::where('status', '!=', 'open')->where('handled_at', '<', $now->copy()->subYears(self::REQUEST_YEARS));

        return $dryRun ? $query->count() : (int) $query->delete();
    }
}
