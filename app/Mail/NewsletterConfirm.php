<?php

namespace App\Mail;

use App\Models\Subscriber;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Double opt-in: after the sign-up form, the address is only on the list once its owner clicks this link. */
class NewsletterConfirm extends Mailable
{
    use Queueable;

    public function __construct(public Subscriber $subscriber) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address((string) config('loopcast.newsletter.from'), 'LoopCasts'),
            subject: 'Please confirm: LoopCasts newsletter',
        );
    }

    public function content(): Content
    {
        return new Content(text: 'mail.newsletter-confirm', with: [
            'name' => $this->subscriber->first_name,
            'confirmUrl' => route('newsletter.confirm', $this->subscriber->token),
            'days' => (int) config('loopcast.newsletter.signup_confirm_days'),
        ]);
    }
}
