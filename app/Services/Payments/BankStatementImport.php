<?php

namespace App\Services\Payments;

use App\Enums\OrderStatus;
use App\Enums\PaymentMatchStatus;
use App\Enums\PaymentSource;
use App\Models\BankStatement;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Imports one uploaded KBC statement (n8n workflow 5 starts it through the API).
 *
 * - Every incoming line becomes a payment, matched by PaymentMatcher: a structured reference
 *   or invoice number with the right amount is linked at once, and the order is completed
 *   (access, confirmation mail). Amount + name is only a suggestion: a person confirms it.
 * - Outgoing lines are costs (hosting, Vimeo, Canva): counted, not stored.
 * - Safe to run again: a line already known (same hash) is not added twice, and a statement
 *   that is done returns its result without importing again.
 * - After a successful import the file is deleted: the payments hold what is needed.
 */
final class BankStatementImport
{
    /** An import that is "importing" for longer than this is taken over (the process died). */
    public const STUCK_MINUTES = 15;

    public function __construct(private readonly PaymentMatcher $matcher) {}

    public function run(BankStatement $statement): BankStatement
    {
        // Claim it: one import at a time, and a finished statement is never imported twice.
        $claimed = BankStatement::query()->whereKey($statement->id)
            ->where(fn ($q) => $q->whereIn('status', [BankStatement::UPLOADED, BankStatement::FAILED])
                ->orWhere(fn ($q) => $q->where('status', BankStatement::IMPORTING)->where('updated_at', '<', now()->subMinutes(self::STUCK_MINUTES))))
            ->update(['status' => BankStatement::IMPORTING, 'error' => null, 'updated_at' => now()]);
        $statement->refresh();

        if ($claimed === 0) {
            return $statement;   // done (its result), or busy in another run
        }

        try {
            $summary = $this->import($statement);
        } catch (Throwable $e) {
            $statement->update(['status' => BankStatement::FAILED, 'error' => mb_substr($e->getMessage(), 0, 500)]);

            throw $e;
        }

        if ($statement->path !== null) {
            Storage::disk(BankStatement::DISK)->delete($statement->path);
        }
        $statement->update(['status' => BankStatement::DONE, 'summary' => $summary, 'path' => null, 'imported_at' => now()]);

        return $statement;
    }

    /** @return array<string, int> */
    private function import(BankStatement $statement): array
    {
        $disk = Storage::disk(BankStatement::DISK);
        if ($statement->path === null || ! $disk->exists($statement->path)) {
            throw new RuntimeException('The uploaded file is missing. Upload the statement again.');
        }

        $counts = array_fill_keys(['lines', 'unreadable', 'costs', 'costs_cents', 'new', 'new_cents', 'known',
            'matched', 'orders_completed', 'suggested', 'unmatched'], 0);
        $reference = CarbonImmutable::parse($statement->created_at);

        foreach (KbcStatement::lines($disk->path($statement->path), $reference) as $line) {
            $counts['lines']++;
            if ($line['skip'] !== null || $line['cents'] === null) {
                $counts['unreadable']++;

                continue;
            }
            if ($line['cents'] < 0) {
                $counts['costs']++;
                $counts['costs_cents'] += -$line['cents'];

                continue;
            }

            $payment = Payment::firstOrCreate(
                ['source' => PaymentSource::KbcCsv, 'external_id' => $line['hash']],
                [
                    'bank_statement_id' => $statement->id,
                    'booked_on' => $line['date'],
                    'amount_cents' => $line['cents'],
                    'currency' => $line['currency'],
                    'counterparty_name' => $line['name'],
                    'counterparty_iban' => $line['iban'],
                    'message' => $line['message'],
                ],
            );

            // Known from an earlier upload (overlapping exports): left as it is. Unless this very
            // statement added it and a failed run stopped before matching it.
            $retry = $payment->bank_statement_id === $statement->id && $payment->match_status === PaymentMatchStatus::Unmatched;
            if (! $payment->wasRecentlyCreated && ! $retry) {
                $counts['known']++;

                continue;
            }

            $counts['new']++;
            $counts['new_cents'] += $payment->amount_cents;
            $this->matcher->match($payment);

            match ($payment->match_status) {
                PaymentMatchStatus::Matched => $counts['matched']++,
                PaymentMatchStatus::Suggested => $counts['suggested']++,
                default => $counts['unmatched']++,
            };

            $order = $payment->invoice?->order?->fresh();
            if ($payment->match_status === PaymentMatchStatus::Matched && $order !== null
                && $order->status === OrderStatus::Paid && $order->payment_reference === "bank:payment-{$payment->id}") {
                $counts['orders_completed']++;
            }
        }

        return $counts;
    }

    /**
     * The mail for finance after the import. Counts and amounts only: no customer names or
     * account numbers in a mail.
     *
     * @return array{subject: string, text: string}
     */
    public static function mail(BankStatement $statement): array
    {
        $s = $statement->summary ?? [];
        $eur = fn (int $cents) => '€ '.number_format($cents / 100, 2, ',', '.');
        $toCheck = ($s['suggested'] ?? 0) + ($s['unmatched'] ?? 0);

        $text = "The bank statement \"{$statement->file_name}\" is imported.\n\n"
            ."New payments: {$s['new']} ({$eur($s['new_cents'])})\n"
            ."- matched automatically: {$s['matched']}, of which {$s['orders_completed']} completed an order (access and confirmation mail sent)\n"
            ."- suggestions to confirm: {$s['suggested']}\n"
            ."- not linked to any invoice: {$s['unmatched']}\n"
            ."Already known from an earlier upload: {$s['known']}\n"
            ."Outgoing payments (costs, not imported): {$s['costs']} ({$eur($s['costs_cents'])})\n"
            .($s['unreadable'] > 0 ? "Unreadable lines: {$s['unreadable']} (check the file)\n" : '')
            ."\n"
            .($toCheck > 0
                ? "To check: {$toCheck} payments. Confirm or link them here:\n".url('/admin/payments')
                : 'Nothing to check.');

        return [
            'subject' => $toCheck > 0 ? "Bank statement imported: {$s['new']} new payments, {$toCheck} to check" : "Bank statement imported: {$s['new']} new payments",
            'text' => $text,
        ];
    }
}
