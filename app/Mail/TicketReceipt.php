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

    /** In the language of the customer's mail (en, nl or fr, App\Services\Support\MailLanguage). */
    public function bodyText(): string
    {
        $ref = $this->ticket->reference;
        $forgot = $this->forgotUrl();

        return match ($this->ticket->language ?? 'en') {
            'nl' => <<<TXT
                Hallo,

                Bedankt voor je mail. We hebben hem ontvangen als ticket {$ref}.
                Je krijgt een antwoord binnen 1 werkdag (maandag tot vrijdag).

                Wachtwoord vergeten? Je kunt meteen zelf een nieuw kiezen:
                {$forgot}

                Wil je iets toevoegen? Antwoord gewoon op deze mail en laat {$ref} in het onderwerp staan.

                Het LoopCasts-team
                TXT,
            'fr' => <<<TXT
                Bonjour,

                Merci pour votre e-mail. Nous l'avons bien reçu sous le ticket {$ref}.
                Vous recevrez une réponse dans un délai d'un jour ouvrable (du lundi au vendredi).

                Mot de passe oublié ? Vous pouvez en choisir un nouveau vous-même, tout de suite :
                {$forgot}

                Vous voulez ajouter quelque chose ? Répondez simplement à cet e-mail en gardant {$ref} dans l'objet.

                L'équipe LoopCasts
                TXT,
            default => $this->english(),
        };
    }

    private function english(): string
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
