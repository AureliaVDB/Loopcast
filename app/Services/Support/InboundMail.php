<?php

namespace App\Services\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A mail to the support address, as n8n reads it from the mailbox (or the import reads it
 * from the old export). Everything in here is written by an outsider: untrusted data.
 */
final readonly class InboundMail
{
    /** Longer mails are cut: nobody writes 50,000 characters of support question. */
    public const MAX_BODY = 50_000;

    public string $fromEmail;

    public string $body;

    public Carbon $receivedAt;

    /** @param list<string> $references */
    public function __construct(
        public string $messageId,
        string $fromEmail,
        public ?string $fromName,
        public string $subject,
        string $body,
        Carbon $receivedAt,
        public ?string $inReplyTo = null,
        public array $references = [],
        public bool $autoSubmitted = false,
    ) {
        $this->fromEmail = Str::lower(trim($fromEmail));
        $this->body = Str::limit(str_replace("\r\n", "\n", $body), self::MAX_BODY, "\n[cut: mail too long]");
        // Mail dates carry the sender's offset (+01:00); the database stores app time (UTC) without one.
        $this->receivedAt = $receivedAt->copy()->setTimezone((string) config('app.timezone'));
    }

    /** "<abc@host>" and "abc@host" are the same Message-ID. */
    public static function normaliseMessageId(?string $id): ?string
    {
        $id = trim((string) $id, " \t\n\r<>");

        return $id === '' ? null : Str::limit($id, 250, '');
    }

    /** @return list<string> */
    public static function parseReferences(?string $header): array
    {
        preg_match_all('/<([^>]+)>/', (string) $header, $matches);

        return array_values(array_filter(array_map(self::normaliseMessageId(...), $matches[1])));
    }

    /** The new text only: quoted earlier mails ("> ...", "On ... wrote:") are not part of the question. */
    public function newText(): string
    {
        $lines = [];
        foreach (explode("\n", $this->body) as $line) {
            if (preg_match('/^\s*(On .+ wrote:|Op .+ schreef .+:|-{2,} ?Original Message|-{2,} ?Oorspronkelijk bericht)/i', $line) === 1) {
                break;
            }
            if (! str_starts_with(ltrim($line), '>')) {
                $lines[] = $line;
            }
        }

        return trim(implode("\n", $lines));
    }
}
