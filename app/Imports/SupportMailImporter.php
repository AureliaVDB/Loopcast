<?php

namespace App\Imports;

use App\Enums\MessageDirection;
use App\Enums\TicketStatus;
use App\Imports\Support\ImportReport;
use App\Models\Customer;
use App\Models\Ticket;
use App\Services\Support\InboundMail;
use App\Services\Support\RiskScanner;
use App\Services\Support\RuleClassifier;
use App\Services\Support\SupportConfig;
use App\Services\Support\SupportTriage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The old support mailbox export (Mail exports/support-inbox.json, 497 mails, May-June 2026)
 * -> closed tickets. Why import old mail:
 * - customer history in the panel ("has this person asked this before?");
 * - the "before" numbers for the evaluation: who answered, how fast, how often twice or never;
 * - test material: the risk rules and the classifier are checked against real mails.
 *
 * Always the keyword rules, never the AI (no cost, same result every run). No mail is sent.
 * Idempotent: legacy_ref "support-inbox:{id}".
 */
final class SupportMailImporter
{
    public function __construct(
        private ImportReport $report,
        private RiskScanner $scanner,
        private RuleClassifier $rules,
    ) {}

    public function run(string $dir, ?string $file = null): void
    {
        $path = $file ?? $dir.'/'.config('loopcast.support.legacy_inbox');
        $mails = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        if (! is_array($mails)) {
            throw new RuntimeException("Support inbox export not found or not JSON: {$path}");
        }

        $hours = [];
        foreach ($mails as $row) {
            $ref = 'support-inbox:'.($row['id'] ?? '?');
            if (! isset($row['id'], $row['from'], $row['date'])) {
                $this->report->note(ImportReport::SKIPPED, 'mail without id, sender or date', $ref);

                continue;
            }
            if (Ticket::where('legacy_ref', $ref)->exists()) {
                $this->report->count('already imported');

                continue;
            }

            $mail = new InboundMail(
                messageId: "legacy-{$row['id']}@support-inbox.invalid",
                fromEmail: (string) $row['from'],
                fromName: null,
                subject: (string) ($row['subject'] ?? ''),
                body: (string) ($row['body'] ?? ''),
                receivedAt: Carbon::parse((string) $row['date'], 'Europe/Brussels'),
            );
            if (SupportConfig::isOwnAddress($mail->fromEmail)) {
                $this->report->note(ImportReport::SKIPPED, 'sent by LoopCasts itself', $ref);

                continue;
            }

            $flags = $this->scanner->scan($mail);
            $category = $this->rules->classify($mail->subject, $mail->newText())->category;
            /** @var list<string> $answeredBy */
            $answeredBy = array_values(array_map('strval', (array) ($row['answered_by'] ?? [])));
            $answeredAt = $answeredBy !== [] && isset($row['hours_to_first_answer'])
                ? $mail->receivedAt->copy()->addMinutes((int) round(((float) $row['hours_to_first_answer']) * 60))
                : null;

            $ticket = Ticket::create([
                'customer_id' => Customer::where('email', $mail->fromEmail)->value('id'),
                'requester_email' => $mail->fromEmail,
                'subject' => Str::limit(trim($mail->subject) !== '' ? trim($mail->subject) : '(no subject)', 250),
                'status' => TicketStatus::Closed,
                'category' => $category,
                'category_source' => 'rules',
                'team' => $category->team(),
                'risk_flags' => $flags === [] ? null : $flags,
                'received_at' => $mail->receivedAt,
                'first_response_due_at' => SupportTriage::dueAt($mail->receivedAt),
                'first_responded_at' => $answeredAt,
                'closed_at' => $answeredAt ?? $mail->receivedAt,
                'legacy_ref' => $ref,
                'legacy_answered_by' => $answeredBy,
            ]);
            $ticket->messages()->create([
                'direction' => MessageDirection::In,
                'message_id' => $mail->messageId,
                'from_email' => $mail->fromEmail,
                'to_email' => SupportConfig::address(),
                'subject' => Str::limit($mail->subject, 250),
                'body' => $mail->body,
                'sent_at' => $mail->receivedAt,
            ]);

            $this->report->count('imported');
            $this->report->count('category: '.$category->value);
            if ($ticket->customer_id !== null) {
                $this->report->count('linked to a customer');
            }
            if ($flags !== []) {
                $this->report->count('suspicious');
                $this->report->note(ImportReport::REVIEW, 'suspicious mail (phishing, hijack or AI manipulation)', $ref, implode(', ', $flags));
            }
            match (count($answeredBy)) {
                0 => $this->report->count('old mailbox: never answered'),
                1 => $this->report->count('old mailbox: answered once'),
                default => $this->report->count('old mailbox: answered twice or more'),
            };
            if ($answeredAt !== null) {
                $hours[] = (float) $row['hours_to_first_answer'];
                if ($answeredAt->greaterThan($ticket->first_response_due_at)) {
                    $this->report->count('old mailbox: later than 1 working day');
                }
            }
        }

        if ($hours !== []) {
            sort($hours);
            $this->report->count('old mailbox: median hours to first answer', (int) round($hours[intdiv(count($hours), 2)]));
        }
    }
}
