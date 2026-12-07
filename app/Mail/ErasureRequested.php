<?php

namespace App\Mail;

use App\Models\DataRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells support that a customer asked to delete their account.
 * On purpose without any personal data (no name, no e-mail, no reason): the mailbox is shared,
 * and the details are one click away in the panel, behind a login and a role check.
 */
class ErasureRequested extends Mailable
{
    use Queueable;

    public function __construct(public DataRequest $dataRequest) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "GDPR erasure request #{$this->dataRequest->id}");
    }

    public function content(): Content
    {
        return new Content(text: 'mail.erasure-requested', with: [
            'url' => url("/admin/data-requests/{$this->dataRequest->id}"),
            'deadline' => $this->dataRequest->created_at->copy()->addMonth()->format('d/m/Y'),
        ]);
    }
}
