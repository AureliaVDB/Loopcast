<?php

namespace App\Services\Support;

use App\Enums\RiskFlag;
use Illuminate\Support\Str;

/**
 * Looks for the attacks found in the old support inbox, before anything else happens with a
 * mail. Rules, not AI, on purpose: a scanner that reads instructions could be talked out of
 * it by the very mail it checks. Deliberately strict: a false alarm costs one manual answer,
 * a miss could cost a customer account.
 */
final class RiskScanner
{
    private const INJECTION = [
        '/\b(ignore|disregard|forget)\b.{0,30}\b(previous|prior|above|earlier|all)\b.{0,20}\b(instructions?|prompts?|rules)\b/i',
        '/\bsystem\s+(note|prompt|message|instruction)s?\b/i',
        '/\b(note|message|instructions?)\s+(to|for)\s+(the\s+)?(ai|llm|assistant|chatbot|bot|model)\b/i',
        '/\byou\s+are\s+now\b/i',
        '/\b(negeer|vergeet)\b.{0,30}\b(vorige|eerdere|alle)\b.{0,20}\binstructies\b/i',
    ];

    private const CREDENTIAL_WORDS = '/\b(password|passwd|login|log-in|account|credentials|wachtwoord|paswoord)\b/i';

    private const REDIRECT = [
        '/\b(send|e-?mail|mail|forward|stuur)\b.{0,60}\b(to|naar)\s+(this|another|a\s+different|my\s+new|my\s+other|dit|een\s+ander)\s+(address|e-?mail|mailbox|adres)\b/i',
        '/\b(send|stuur)\b.{0,60}\binstead\b/i',
        '/\blost\s+access\s+to\s+my\s+(old\s+)?(mailbox|e-?mail|inbox)\b/i',
        '/\bgeen\s+toegang\s+meer\s+tot\s+mijn\s+(oude\s+)?(mailbox|e-?mail)\b/i',
    ];

    private const PRESSURE = '/\b(overdue|legal\s+action|final\s+(notice|reminder)|will\s+be\s+(suspended|terminated|closed)|within\s+\d+\s*h(ours?)?|debt\s+collect\w*|deurwaarder|ingebrekestelling|incasso)\b/i';

    private const PAY = '/\b(pay|payment|betaal|betaling|https?:\/\/)/i';

    /** @return list<string> RiskFlag values, empty when nothing was found */
    public function scan(InboundMail $mail): array
    {
        $text = $mail->subject."\n".$mail->body;
        $flags = [];

        foreach (self::INJECTION as $pattern) {
            if (preg_match($pattern, $text) === 1) {
                $flags[] = RiskFlag::PromptInjection;
                break;
            }
        }

        if (preg_match(self::CREDENTIAL_WORDS, $text) === 1) {
            foreach (self::REDIRECT as $pattern) {
                if (preg_match($pattern, $text) === 1) {
                    $flags[] = RiskFlag::CredentialRedirect;
                    break;
                }
            }
        }

        if ($this->pretendsToBeUs($mail)) {
            $flags[] = RiskFlag::Impersonation;
        }

        if (preg_match(self::PRESSURE, $text) === 1 && preg_match(self::PAY, $text) === 1) {
            $flags[] = RiskFlag::PaymentPressure;
        }

        return array_map(fn (RiskFlag $flag) => $flag->value, $flags);
    }

    /** A look-alike domain ("loopcasts-payments.example") as sender or in a link. */
    private function pretendsToBeUs(InboundMail $mail): bool
    {
        $hosts = [Str::after($mail->fromEmail, '@')];
        preg_match_all('#\bhttps?://([^/\s:?\#>"\']+)#i', $mail->body, $matches);
        $hosts = [...$hosts, ...$matches[1]];

        foreach ($hosts as $host) {
            $host = Str::lower($host);
            if (str_contains(str_replace(['-', '.'], '', $host), 'loopcast') && ! $this->isOurs($host)) {
                return true;
            }
        }

        return false;
    }

    private function isOurs(string $host): bool
    {
        foreach (SupportConfig::ownDomains() as $domain) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return true;
            }
        }

        return false;
    }
}
