<?php

namespace App\Services\Support;

use App\Enums\MessageDirection;
use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Mail\TicketAnswer;
use App\Mail\TicketMail;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Services\Privacy\Anonymiser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;

/**
 * What staff do with a ticket in the panel. Sending is the human approval step: a draft
 * (from a template now, from Claude later) only reaches a customer through answer(), and
 * answer() is only called from a button a logged-in staff member presses.
 */
final class TicketDesk
{
    public function answer(Ticket $ticket, User $staff, string $text): TicketMessage
    {
        $text = trim($text);
        if ($text === '') {
            throw new InvalidArgumentException('The answer is empty.');
        }
        if (str_ends_with($ticket->requester_email, Anonymiser::ERASED_DOMAIN)) {
            throw new InvalidArgumentException('This customer was erased (GDPR): there is no address to answer.');
        }

        $messageId = TicketMail::newMessageId();
        $mail = new TicketAnswer($ticket, $messageId, $ticket->lastInbound()?->message_id, $text);
        Mail::to($ticket->requester_email)->send($mail);   // first send: if it fails, nothing is recorded as answered

        return DB::transaction(function () use ($ticket, $staff, $mail, $messageId, $text) {
            $message = $ticket->messages()->create([
                'direction' => MessageDirection::Out,
                'kind' => TicketMessage::KIND_ANSWER,
                'message_id' => $messageId,
                'from_email' => (string) config('mail.from.address'),
                'to_email' => $ticket->requester_email,
                'subject' => $mail->subjectLine(),
                'body' => $text,
                'author_id' => $staff->id,
                'sent_at' => now(),
            ]);
            $ticket->update([
                'status' => TicketStatus::Waiting,
                'first_responded_at' => $ticket->first_responded_at ?? now(),
                'assigned_to' => $ticket->assigned_to ?? $staff->id,
                'draft' => null,
                'draft_source' => null,
            ]);

            return $message;
        });
    }

    public function note(Ticket $ticket, User $staff, string $text): TicketMessage
    {
        return $ticket->messages()->create([
            'direction' => MessageDirection::Note,
            'body' => trim($text),
            'author_id' => $staff->id,
            'sent_at' => now(),
        ]);
    }

    public function assign(Ticket $ticket, ?User $staff): void
    {
        $ticket->update(['assigned_to' => $staff?->id]);
    }

    /** A person corrects the category: the team follows, the source becomes "staff" (useful to measure the rules/AI). */
    public function recategorise(Ticket $ticket, TicketCategory $category): void
    {
        $ticket->update(['category' => $category, 'category_source' => 'staff', 'team' => $category->team()]);
    }

    public function close(Ticket $ticket): void
    {
        $ticket->update(['status' => TicketStatus::Closed, 'closed_at' => now(), 'draft' => null, 'draft_source' => null]);
    }

    public function reopen(Ticket $ticket): void
    {
        $ticket->update(['status' => TicketStatus::Open, 'closed_at' => null]);
    }
}
