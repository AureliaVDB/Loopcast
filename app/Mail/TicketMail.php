<?php

namespace App\Mail;

use App\Models\Ticket;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Support\Str;

/**
 * A mail from support about a ticket. Plain text. Threading:
 * - Message-ID: ours, stored on the ticket message, so the customer's reply (In-Reply-To) finds the ticket;
 * - In-Reply-To / References: the customer's mail, so it shows as one conversation in their mail client;
 * - "[T-000123]" in the subject: the fallback when a mail client drops those headers.
 * Reply-To is support@ (config mail.reply_to), so the answer to the answer is a ticket again.
 */
abstract class TicketMail extends Mailable
{
    use Queueable;

    public function __construct(
        public Ticket $ticket,
        public string $messageId,
        public ?string $inReplyTo = null,
    ) {}

    abstract public function bodyText(): string;

    /** Mark automatic mails, so out-of-office replies do not answer them (no mail loops). */
    protected function isAutomatic(): bool
    {
        return false;
    }

    public static function newMessageId(): string
    {
        return Str::uuid()->toString().'@'.Str::after((string) config('loopcast.support_email'), '@');
    }

    public function subjectLine(): string
    {
        $subject = trim((string) preg_replace(['/^((re|fw|fwd|aw|antw)\s*:\s*)+/i', Ticket::REFERENCE_PATTERN], '', $this->ticket->subject));

        return "[{$this->ticket->reference}] Re: ".Str::limit($subject !== '' ? $subject : 'your question', 150);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine());
    }

    public function headers(): Headers
    {
        $text = $this->inReplyTo !== null ? ['In-Reply-To' => "<{$this->inReplyTo}>"] : [];
        if ($this->isAutomatic()) {
            $text['Auto-Submitted'] = 'auto-replied';
        }

        return new Headers(
            messageId: $this->messageId,
            references: $this->inReplyTo !== null ? [$this->inReplyTo] : [],
            text: $text,
        );
    }

    public function content(): Content
    {
        return new Content(text: 'mail.ticket', with: ['body' => $this->bodyText()]);
    }
}
