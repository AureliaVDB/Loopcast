<?php

namespace App\Services\Support;

use App\Enums\TicketCategory;
use App\Models\Ticket;

/**
 * Decides whether a new ticket is answered at once, without a person. Only the questions where
 * the right answer is always the same fixed text, and nothing about money or decisions:
 *
 * - forgot password: the "Forgot password" link (the link only goes to the address on the account)
 * - video won't play: the firewall / ad-blocker / browser checklist
 * - paid, where is my login: only when a recent payment is really there; then "your access works"
 *
 * The answer is the template draft (DraftWriter), never AI text. The AI may sort the mail, but on
 * its own it never makes the platform write to a customer: the keyword rules must agree.
 */
final class AutoAnswer
{
    public const CATEGORIES = [TicketCategory::Password, TicketCategory::Playback, TicketCategory::AccessAfterPayment];

    public const FOOTER = 'This is an automatic answer. Did it not solve your question? Just reply to this mail and a person will help you.';

    public const FOOTERS = [
        'en' => self::FOOTER,
        'nl' => 'Dit is een automatisch antwoord. Heeft het je vraag niet opgelost? Antwoord gewoon op deze mail en iemand helpt je verder.',
        'fr' => 'Ceci est une réponse automatique. Elle n\'a pas résolu votre question ? Répondez simplement à cet e-mail et une personne vous aidera.',
    ];

    public function __construct(private readonly RuleClassifier $rules) {}

    public static function enabled(): bool
    {
        return (bool) config('loopcast.support.auto_answer', false);
    }

    /** @param string $question the customer's own text (without quoted history) */
    public function allows(Ticket $ticket, string $question): bool
    {
        if (! self::enabled() || $ticket->isSuspicious() || $ticket->draft === null) {
            return false;
        }
        if (! in_array($ticket->category, self::CATEGORIES, true)) {
            return false;
        }
        // Sorted by the AI: the rules must reach the same category.
        if ($ticket->category_source !== 'rules'
            && $this->rules->classify($ticket->subject, $question)->category !== $ticket->category) {
            return false;
        }
        // "Paid, no login" only when the payment is really there; otherwise a person looks at it.
        if ($ticket->category === TicketCategory::AccessAfterPayment
            && DraftWriter::recentPaidOrder($ticket->customer) === null) {
            return false;
        }

        return true;
    }

    public static function text(string $draft, string $lang = 'en'): string
    {
        return rtrim($draft)."\n\n-- \n".(self::FOOTERS[$lang] ?? self::FOOTER);
    }
}
