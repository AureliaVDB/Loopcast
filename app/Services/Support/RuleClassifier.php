<?php

namespace App\Services\Support;

use App\Enums\TicketCategory;

/**
 * Keyword rules (English and Dutch) for the support mix in the handbook. The body decides
 * (subjects in the old inbox were often "Question" or "Re: Re: invoice"); the subject is
 * only used when the body says nothing recognisable.
 *
 * The order matters: "I paid the invoice but have no login" is about access, not about the
 * invoice or the password, so access is checked first.
 */
final class RuleClassifier implements TicketClassifier
{
    /** @var array<string, list<string>> category value => patterns (any match) */
    private const RULES = [
        'access_after_payment' => [
            '/\b(paid|payment|transferred|betaald|overgeschreven|overschrijving)\b.{0,120}\b(log ?in|access|start|heard nothing|nothing happened|toegang|niets gehoord)\b/is',
            '/\b(log ?in|access|toegang)\b.{0,80}\b(paid|payment|betaald)\b/is',
            // French (the automatic answers exist in French too)
            '/(payé|paiement|virement)\b.{0,120}\b(accès|connexion|identifiant|rien reçu)/isu',
        ],
        'cancel_refund' => [
            '/\b(refund|money back|terugbetal\w*|geld terug)\b/i',
            '/\b(cancel|stop|end|opzeggen|stopzetten)\b.{0,40}\b(subscription|abonnement|membership|plan)\b/i',
            '/\b(subscription|abonnement)\b.{0,40}\b(cancel|stop|opzeggen|stopzetten)\b/i',
        ],
        'team_seats' => [
            '/\b(seats?|licen[cs]e for|new colleague|nieuwe collega|left (our|the) company|team member)\b/i',
        ],
        'password' => [
            '/\b(password|passwd|wachtwoord|paswoord)\b/i',
            '/\b(can\'?t|cannot|unable to|kan niet)\b.{0,20}\b(log ?in|sign ?in|inloggen|aanmelden)\b/i',
            '/\bmot de passe\b|\b(ne peux pas|n\'arrive pas à)\b.{0,10}\b(me )?connecter\b/iu',
        ],
        'invoice' => [
            '/\b(invoice|factuur|facturen|receipt|vat number|btw|po[ -]?number|purchase order|bestelbon|facture|factures|numéro de tva)\b/iu',
        ],
        'playback' => [
            '/\b(player|won\'?t play|don\'?t play|doesn\'?t play|not playing|keeps loading|buffer\w*|grey box|gray box|black screen|stays? (black|grey|gray)|speelt niet|laadt niet)\b/i',
            '/\b(vidéo|video|lecteur)\b.{0,40}\b(ne (marche|fonctionne|se lance|démarre|charge) pas|reste noire?|reste grise?|charge sans fin)/iu',
        ],
        'find_video' => [
            '/\b(which|what) (video|lesson|one|course)\b/i',
            '/\b(in which|is there a) (video|lesson)\b/i',
            '/\bwhere (was|is) the (part|bit|lesson|video)\b/i',
            '/\b(welke|in welke) (video|les)\b/i',
            '/\blesson where\b/i',
        ],
        'course_request' => [
            '/\b(a|new) course (on|about)\b/i',
            '/\bcourse about\b.{0,40}\b(coming|planned|planning)\b/i',
            '/\b(are you planning|suggestion|would love a course|zou graag een cursus|nieuwe cursus)\b/i',
        ],
    ];

    /** Sales and partners: Marieke answers these herself (workshops are hers, not automated). */
    private const NOT_A_SUPPORT_QUESTION = '/\b(workshop|partnership|affiliate|seo services|student discount|studentenkorting)\b/i';

    public function classify(string $subject, string $body): Classification
    {
        $category = $this->match($body) ?? $this->match($subject) ?? TicketCategory::Other;

        return new Classification($category, 'rules');
    }

    private function match(string $text): ?TicketCategory
    {
        if (trim($text) === '' || preg_match(self::NOT_A_SUPPORT_QUESTION, $text) === 1) {
            return null;
        }

        foreach (self::RULES as $category => $patterns) {
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $text) === 1) {
                    return TicketCategory::from($category);
                }
            }
        }

        return null;
    }
}
