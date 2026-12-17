<?php

namespace App\Services\Support;

use Illuminate\Support\Str;

/**
 * Which language a support mail is in (en, nl or fr), so the receipt and the automatic answers
 * go out in it. A local count of typical words: no AI, no cost, the same answer every time, and
 * it works with the AI switched off. Not sure (too short, mixed, too close) = English.
 */
final class MailLanguage
{
    public const LANGUAGES = ['en', 'nl', 'fr'];

    /** Common words that are typical for one language. Words two of them share ("je", "de", "is", "video") are left out. */
    private const WORDS = [
        'en' => ['the', 'and', 'my', 'you', 'your', 'not', 'can', 'cannot', 'password', 'forgot', 'paid', 'please', 'thanks', 'thank',
            'hi', 'hello', 'with', 'have', 'what', 'how', 'where', 'still', 'does', 'doesn', 'work', 'login', 'would', 'could', 'just', 'it'],
        'nl' => ['ik', 'mijn', 'het', 'een', 'niet', 'wat', 'hoe', 'kan', 'kun', 'wachtwoord', 'vergeten', 'inloggen', 'betaald', 'factuur',
            'graag', 'bedankt', 'groetjes', 'hallo', 'dag', 'nog', 'steeds', 'maar', 'met', 'voor', 'van', 'ook', 'heb', 'wil', 'jullie',
            'toegang', 'werkt', 'geen', 'waar', 'alvast', 'dank', 'laadt', 'speelt', 'af', 'zijn', 'dit', 'deze', 'er'],
        'fr' => ['bonjour', 'merci', 'mot', 'passe', 'oublié', 'mon', 'ma', 'mes', 'vous', 'votre', 'vos', 'le', 'la', 'les', 'des', 'une',
            'est', 'pas', 'ne', 'et', 'pour', 'avec', 'accès', 'payé', 'facture', 'vidéo', 'cordialement', 'compte', 'connecter', 'ai',
            'suis', 'peux', 'pouvez', 'toujours', 'mais', 'ça', 'ce', 'qui', 'que', 'sur'],
    ];

    public static function detect(string $subject, string $body): string
    {
        $words = preg_split('/[^\p{L}]+/u', Str::lower($subject.' '.$body), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $scores = [];
        foreach (self::WORDS as $language => $typical) {
            $scores[$language] = count(array_filter($words, fn (string $w) => in_array($w, $typical, true)));
        }
        arsort($scores);
        [$best, $second] = [array_key_first($scores), array_values($scores)[1]];

        // At least two typical words, and more than any other language.
        return $scores[$best] >= 2 && $scores[$best] > $second ? $best : 'en';
    }
}
