<?php

namespace App\Services\Support;

use Illuminate\Support\Str;

/** The support settings from config/loopcast.php, in one place. */
final class SupportConfig
{
    public static function address(): string
    {
        return Str::lower((string) config('loopcast.support_email'));
    }

    /**
     * Domains that really are LoopCasts: the support mailbox's domain, the app's host and any
     * listed in SUPPORT_OWN_DOMAINS. Not the sender domain: that may be a shared one
     * (Laravel's default is example.com), and customers write from shared domains too.
     *
     * @return list<string>
     */
    public static function ownDomains(): array
    {
        $domains = [
            Str::after(self::address(), '@'),
            (string) parse_url((string) config('app.url'), PHP_URL_HOST),
            ...(array) config('loopcast.support.own_domains', []),
        ];

        return array_values(array_unique(array_filter(array_map(fn ($d) => Str::lower(trim((string) $d)), $domains))));
    }

    /** Mail sent by the platform itself (or its automation): never a ticket, so no mail loops. */
    public static function isOwnAddress(string $email): bool
    {
        $email = Str::lower(trim($email));
        $domain = Str::after($email, '@');

        return $email === Str::lower((string) config('mail.from.address'))
            || in_array($domain, self::ownDomains(), true)
            || Str::endsWith($domain, '.internal');
    }
}
