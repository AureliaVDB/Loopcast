<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Carbon;

/** 30 days before an inactive account is erased (privacy:prune). */
class InactiveAccountWarning extends Mailable
{
    use Queueable;

    public function __construct(public Carbon $eraseOn) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'We will delete your LoopCasts account on '.$this->eraseOn->format('d/m/Y'));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.inactive-account-warning', with: [
            'date' => $this->eraseOn->format('d/m/Y'),
            'login' => route('login'),
        ]);
    }
}
