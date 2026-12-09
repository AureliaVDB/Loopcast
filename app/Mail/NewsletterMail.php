<?php

namespace App\Mail;

use App\Models\Newsletter;
use App\Models\Subscriber;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * One newsletter to one person. Plain text, no tracking pixel and no tracked links.
 *
 * Every mail has a personal unsubscribe link in the text and in the List-Unsubscribe header, with
 * List-Unsubscribe-Post (RFC 8058): the mail client's own "Unsubscribe" button works in one click.
 * The mail to the old list ("reconfirm") also has the confirm link and the date the address is deleted.
 */
class NewsletterMail extends Mailable
{
    use Queueable;

    public function __construct(public Newsletter $newsletter, public Subscriber $subscriber, public bool $test = false) {}

    public function envelope(): Envelope
    {
        // Replies go to support (config/mail.php reply_to, for every mail) and become tickets.
        return new Envelope(
            from: new Address((string) config('loopcast.newsletter.from'), 'LoopCasts'),
            subject: ($this->test ? '[TEST] ' : '').$this->newsletter->subject,
        );
    }

    public function headers(): Headers
    {
        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->unsubscribeUrl().'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.newsletter', with: [
            'body' => $this->personalised($this->newsletter->body),
            'reconfirm' => $this->newsletter->isReconfirm(),
            'confirmUrl' => route('newsletter.confirm', $this->subscriber->token),
            'deleteOn' => now()->addDays((int) config('loopcast.newsletter.reconfirm_days'))->format('d/m/Y'),
            'unsubscribeUrl' => $this->unsubscribeUrl(),
        ]);
    }

    public function unsubscribeUrl(): string
    {
        return route('newsletter.unsubscribe', ['token' => $this->subscriber->token, 'n' => $this->newsletter->id]);
    }

    /** "[FIRST_NAME]" becomes the first name, or "there" ("Hi there") when it is unknown. */
    private function personalised(string $body): string
    {
        return str_replace('[FIRST_NAME]', $this->subscriber->first_name ?: 'there', $body);
    }
}
