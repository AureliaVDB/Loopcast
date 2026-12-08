<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A short plain-text alert to the admin: something is down, or back up. */
class MonitoringAlert extends Mailable
{
    use Queueable;

    public function __construct(public string $alertSubject, public string $body) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->alertSubject);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.monitoring-alert', with: ['body' => $this->body]);
    }
}
