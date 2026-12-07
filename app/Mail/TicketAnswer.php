<?php

namespace App\Mail;

use App\Models\Ticket;

/** An answer a staff member wrote (or approved) in the panel. */
class TicketAnswer extends TicketMail
{
    public function __construct(Ticket $ticket, string $messageId, ?string $inReplyTo, public string $body)
    {
        parent::__construct($ticket, $messageId, $inReplyTo);
    }

    public function bodyText(): string
    {
        return $this->body;
    }
}
