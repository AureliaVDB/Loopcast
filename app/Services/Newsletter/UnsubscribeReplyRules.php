<?php

namespace App\Services\Newsletter;

/**
 * Is this reply to the newsletter a request to be taken off the list? Keyword rules in English,
 * Dutch and French: the 46 old replies are all short ("Graag uitschrijven", "STOP", "remove"),
 * so no AI is needed, and the same reply always gets the same answer.
 *
 * The mail text is untrusted: it only decides yes or no for its own sender. An address written in
 * the text ("also remove my colleague x@...") is never acted on.
 */
final class UnsubscribeReplyRules
{
    private const PATTERN = '/\b(unsubscribe|unsubscribing|uitschrijven|uitschrijving|schrijf\s+me\s+uit|afmelden|meld\s+me\s+af|d[ée]sabonner|d[ée]sinscri\w*|remove|stop|take\s+me\s+off|no\s+more\s+mails?)\b/iu';

    public function wantsOff(string $body): bool
    {
        // Only the reply itself: the quoted newsletter below it ("> ...", "On ... wrote:") could contain any word.
        $own = preg_split('/^(>|On .+wrote:|Op .+schreef.+:|-----Original Message-----)/mu', $body, 2)[0] ?? $body;

        return preg_match(self::PATTERN, $own) === 1;
    }
}
