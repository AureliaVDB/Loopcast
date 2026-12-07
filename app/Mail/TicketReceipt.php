<?php

namespace App\Mail;

/**
 * The fixed receipt ("we got your mail"). Fixed on purpose: no AI, no copy of the customer's
 * text (a receipt to a spoofed sender must not leak anything or carry an attacker's words).
 * Not sent for suspicious mails (App\Services\Support\SupportTriage).
 */
class TicketReceipt extends TicketMail
{
    protected function isAutomatic(): bool
    {
        return true;
    }

    public function bodyText(): string
    {
        return <<<TXT
            Hello,

            Thanks for your mail. We received it as ticket {$this->ticket->reference}.
            You get an answer within 1 working day (Monday to Friday).

            Forgot your password? You can set a new one yourself, straight away:
            {$this->forgotUrl()}

            Want to add something? Just reply to this mail and keep {$this->ticket->reference} in the subject.

            The LoopCasts team
            TXT;
    }

    private function forgotUrl(): string
    {
        return route('password.request');
    }
}
