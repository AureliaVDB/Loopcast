<?php

namespace App\Services\Support;

use App\Enums\MessageDirection;
use App\Enums\TicketStatus;
use App\Mail\TicketMail;
use App\Mail\TicketReceipt;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\TicketMessage;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * A mail to support@ becomes a ticket (or a new message in its ticket). Called by n8n
 * workflow 3 through POST /api/support/inbound; the import and the tests use it directly.
 *
 * 1. skip: own mail and auto-replies (no mail loops), and mails already seen (Message-ID)
 * 2. thread: a reply (In-Reply-To / References, or "[T-000123]" from the same sender) joins its ticket
 * 3. risk check (rules), then category (rules, or AI when switched on, never for risky mail)
 * 4. team, deadline (1 working day), customer link, a draft answer from the customer's data
 * 5. a fixed receipt with the ticket number, except for risky mail; or, for a few simple
 *    questions, the fixed answer at once instead (AutoAnswer)
 *
 * Nothing in the mail's text can trigger an action: it is only stored, scanned and sorted.
 */
final class SupportTriage
{
    public function __construct(
        private RiskScanner $scanner,
        private TicketClassifier $classifier,
        private RuleClassifier $rules,
        private DraftWriter $drafts,
        private AutoAnswer $autoAnswer,
        private TicketDesk $desk,
        private AiDraftWriter $aiDrafts,
    ) {}

    public function ingest(InboundMail $mail, bool $sendReceipt = true): TriageResult
    {
        if (! filter_var($mail->fromEmail, FILTER_VALIDATE_EMAIL)) {
            return TriageResult::ignored('no valid sender address');
        }
        if (SupportConfig::isOwnAddress($mail->fromEmail)) {
            return TriageResult::ignored('sent by LoopCasts itself');
        }
        if ($mail->autoSubmitted) {
            return TriageResult::ignored('automatic reply (out of office, bounce)');
        }

        $known = TicketMessage::where('message_id', $mail->messageId)->first();
        if ($known !== null) {
            return TriageResult::duplicate($known->ticket);
        }

        $flags = $this->scanner->scan($mail);
        $existing = $this->findThread($mail);

        return $existing !== null
            ? $this->addToThread($existing, $mail, $flags)
            : $this->open($mail, $flags, $sendReceipt);
    }

    private function findThread(InboundMail $mail): ?Ticket
    {
        $ids = array_values(array_filter([$mail->inReplyTo, ...$mail->references]));
        if ($ids !== []) {
            $message = TicketMessage::whereIn('message_id', $ids)->latest('id')->first();
            if ($message !== null) {
                return $message->ticket;
            }
        }

        // The subject tag only counts from the person who opened the ticket: a stranger cannot
        // add text to someone else's ticket by typing its number.
        if (preg_match(Ticket::REFERENCE_PATTERN, $mail->subject, $match) === 1) {
            return Ticket::whereKey((int) $match[1])->where('requester_email', $mail->fromEmail)->first();
        }

        return null;
    }

    /** @param list<string> $flags */
    private function addToThread(Ticket $ticket, InboundMail $mail, array $flags): TriageResult
    {
        DB::transaction(function () use ($ticket, $mail, $flags) {
            $this->storeMessage($ticket, $mail);
            $allFlags = array_values(array_unique([...($ticket->risk_flags ?? []), ...$flags]));
            $ticket->update([
                'status' => $ticket->status === TicketStatus::New ? TicketStatus::New : TicketStatus::Open,
                'closed_at' => null,
                'risk_flags' => $allFlags === [] ? null : $allFlags,
                'draft' => $flags === [] ? $ticket->draft : null,   // a risky reply: no suggestion
                'draft_source' => $flags === [] ? $ticket->draft_source : null,
            ]);
        });

        return TriageResult::threaded($ticket->refresh());
    }

    /** @param list<string> $flags */
    private function open(InboundMail $mail, array $flags, bool $sendReceipt): TriageResult
    {
        $question = $mail->newText();
        // Risky mail never goes to the AI: the rules sort it.
        $classification = $flags === []
            ? $this->classifier->classify($mail->subject, $question)
            : $this->rules->classify($mail->subject, $question);

        $ticket = DB::transaction(function () use ($mail, $flags, $classification, $question) {
            $ticket = Ticket::create([
                'customer_id' => Customer::where('email', $mail->fromEmail)->value('id'),
                'requester_email' => $mail->fromEmail,
                'requester_name' => $mail->fromName !== null ? Str::limit(trim($mail->fromName), 120, '') : null,
                'subject' => Str::limit(trim($mail->subject) !== '' ? trim($mail->subject) : '(no subject)', 250),
                'language' => MailLanguage::detect($mail->subject, $question),
                'status' => TicketStatus::New,
                'category' => $classification->category,
                'category_source' => $classification->source,
                'team' => $classification->category->team(),
                'risk_flags' => $flags === [] ? null : $flags,
                'received_at' => $mail->receivedAt,
                'first_response_due_at' => self::dueAt($mail->receivedAt),
            ]);
            $this->storeMessage($ticket, $mail);

            $draft = $this->drafts->for($ticket, $question);
            if ($draft !== null) {
                $ticket->update(['draft' => $draft['text'], 'draft_source' => $draft['source']]);
            }

            return $ticket;
        });

        // A simple question with a fixed answer is answered at once, instead of the receipt.
        // Only live mail ($sendReceipt): the import of old mail never answers anyone.
        if ($sendReceipt && $flags === [] && $this->autoAnswer->allows($ticket, $question)) {
            try {
                $this->desk->answerAutomatically($ticket, (string) $ticket->draft);

                return TriageResult::created($ticket->refresh());
            } catch (Throwable $e) {
                // Not sent: the draft stays for a person, and the customer still gets the receipt.
                Log::warning("Automatic answer for {$ticket->reference} not sent", ['error' => $e->getMessage()]);
            }
        }

        if ($sendReceipt && $flags === []) {
            $this->sendReceipt($ticket, $mail->messageId);

            // The ticket waits for a person: Claude writes the draft in the customer's language
            // (the fixed draft stays when it cannot). After the receipt, so the customer does not wait.
            $this->aiDrafts->improve($ticket, $question);
        }

        return TriageResult::created($ticket->refresh());
    }

    /** The promise in the handbook: an answer within 1 working day. Weekends do not count. */
    public static function dueAt(DateTimeInterface $received): Carbon
    {
        return Carbon::instance($received)->addWeekday();
    }

    private function storeMessage(Ticket $ticket, InboundMail $mail): void
    {
        $ticket->messages()->create([
            'direction' => MessageDirection::In,
            'message_id' => $mail->messageId,
            'from_email' => $mail->fromEmail,
            'to_email' => SupportConfig::address(),
            'subject' => Str::limit($mail->subject, 250),
            'body' => $mail->body,
            'sent_at' => $mail->receivedAt,
        ]);
    }

    /** A failed receipt must not lose the ticket: it is logged, the ticket stays. */
    private function sendReceipt(Ticket $ticket, string $inReplyTo): void
    {
        $messageId = TicketMail::newMessageId();
        $mail = new TicketReceipt($ticket, $messageId, $inReplyTo);

        try {
            Mail::to($ticket->requester_email)->send($mail);
        } catch (Throwable $e) {
            Log::warning("Receipt for {$ticket->reference} not sent", ['error' => $e->getMessage()]);

            return;
        }

        $ticket->messages()->create([
            'direction' => MessageDirection::Out,
            'kind' => TicketMessage::KIND_RECEIPT,
            'message_id' => $messageId,
            'from_email' => (string) config('mail.from.address'),
            'to_email' => $ticket->requester_email,
            'subject' => $mail->subjectLine(),
            'body' => $mail->bodyText(),
            'sent_at' => now(),
        ]);
    }
}
