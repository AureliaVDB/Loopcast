<?php

namespace App\Mail;

use App\Enums\DataRequestStatus;
use App\Models\DataRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells the customer their erasure request was carried out or rejected (and why).
 * Sent to the address captured before erasure: afterwards the platform no longer knows it.
 */
class DataRequestHandled extends Mailable
{
    use Queueable;

    public function __construct(public DataRequest $dataRequest) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->dataRequest->status === DataRequestStatus::Done
            ? 'Your LoopCasts account has been deleted'
            : 'Your request to delete your LoopCasts account');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.data-request-handled', with: [
            'done' => $this->dataRequest->status === DataRequestStatus::Done,
        ]);
    }
}
