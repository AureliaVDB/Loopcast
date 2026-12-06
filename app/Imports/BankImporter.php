<?php

namespace App\Imports;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMatchStatus;
use App\Enums\PaymentSource;
use App\Imports\Support\CsvReader;
use App\Imports\Support\ImportReport;
use App\Imports\Support\Normalise;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Payments\PaymentMatcher;
use Carbon\CarbonImmutable;

/**
 * KBC CSV export -> payments, then the matcher links them to invoices.
 *
 * KBC gives no transaction id, so a line is identified by a hash of the whole line
 * (the running balance makes every line unique): importing the same file twice adds nothing.
 * Outgoing amounts (hosting, Vimeo, Canva, ...) are costs, not customer payments: skipped and totalled.
 */
final class BankImporter
{
    public const DEFAULT_FILE = 'ADMIN (new)/bank/KBC export 2026-01-01 to 2026-06-30.csv';

    public function __construct(private ImportReport $report, private CarbonImmutable $snapshot, private PaymentMatcher $matcher) {}

    public function run(string $dir, ?string $file = null): void
    {
        $path = $file ?? $dir.'/'.self::DEFAULT_FILE;
        $costs = 0;

        foreach (CsvReader::rows($path, ';') as $row) {
            $v = $row['values'];
            $ref = "bank line {$row['line']}";
            $cents = Normalise::cents($v['bedrag'] ?? null);
            [$date, $note] = Normalise::date($v['datum'] ?? null, $this->snapshot->year, $this->snapshot->addYear());

            if ($cents === null || $date === null) {
                $this->report->note(ImportReport::SKIPPED, 'bank line without a readable date or amount', $ref, $row['raw']);

                continue;
            }

            if ($note !== null) {
                $this->report->note(ImportReport::FIXED, 'bank date format', $ref, $note);
            }

            if ($cents < 0) {
                $costs += $cents;
                $this->report->count('outgoing payments (costs, not imported)');

                continue;
            }

            $payment = Payment::firstOrCreate(
                ['source' => PaymentSource::KbcCsv, 'external_id' => sha1($row['raw'])],
                [
                    'booked_on' => $date,
                    'amount_cents' => $cents,
                    'currency' => strtoupper((string) Normalise::text($v['munt'] ?? null) ?: 'EUR'),
                    'counterparty_name' => Normalise::text($v['naam tegenpartij'] ?? null),
                    'counterparty_iban' => Normalise::text($v['rekening tegenpartij'] ?? null),
                    'message' => Normalise::text($v['vrije mededeling'] ?? null),
                ],
            );

            $this->report->count($payment->wasRecentlyCreated ? 'payments created' : 'payments unchanged');

            if ($payment->match_status !== PaymentMatchStatus::Unmatched) {
                continue;   // already matched, suggested, confirmed or ignored in an earlier run
            }

            $this->matchOne($payment, $ref);
        }

        $this->report->count('outgoing payments total (EUR, rounded)', (int) round(abs($costs) / 100));
        $this->summarise();
    }

    private function matchOne(Payment $payment, string $ref): void
    {
        $before = null;
        $numbers = PaymentMatcher::invoiceNumbersIn((string) $payment->message, $payment->booked_on->year);

        if ($numbers !== []) {
            $before = Invoice::whereIn('number', $numbers)->pluck('status', 'id');
        }

        $this->matcher->match($payment);

        if ($payment->match_status === PaymentMatchStatus::Matched && $before !== null && ($before[$payment->invoice_id] ?? null) === InvoiceStatus::Open) {
            $this->report->note(ImportReport::REVIEW, 'paid according to the bank, but not green in the register', $ref, "{$payment->invoice?->number}, {$payment->booked_on->toDateString()}");
        }

        if ($payment->match_status === PaymentMatchStatus::Suggested && $payment->match_method === PaymentMatcher::METHOD_INVOICE_NUMBER) {
            $this->report->note(ImportReport::REVIEW, 'invoice number found, but the amount differs', $ref, sprintf('%s: paid %s, invoice %s', $payment->invoice?->number, number_format($payment->amount_cents / 100, 2, ',', '.'), number_format((int) $payment->invoice?->total_cents / 100, 2, ',', '.')));
        }

        if ($payment->match_status === PaymentMatchStatus::Unmatched) {
            $this->report->note(ImportReport::REVIEW, 'payment not linked to any invoice', $ref, sprintf('%s, %s, "%s"', $payment->counterparty_name, number_format($payment->amount_cents / 100, 2, ',', '.'), $payment->message));
        }
    }

    private function summarise(): void
    {
        foreach (PaymentMatchStatus::cases() as $status) {
            $this->report->count("payments {$status->value}", Payment::where('source', PaymentSource::KbcCsv)->where('match_status', $status)->count());
        }

        $this->report->count('payments matched by invoice number', Payment::where('source', PaymentSource::KbcCsv)->where('match_method', PaymentMatcher::METHOD_INVOICE_NUMBER)->count());
        $this->report->count('payments suggested by amount + name', Payment::where('source', PaymentSource::KbcCsv)->where('match_method', PaymentMatcher::METHOD_AMOUNT_NAME)->count());
        $this->report->count('legacy invoices still open', Invoice::where('is_legacy', true)->where('status', InvoiceStatus::Open)->count());
    }
}
