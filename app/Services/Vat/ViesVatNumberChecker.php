<?php

namespace App\Services\Vat;

use Illuminate\Http\Client\Factory as Http;
use Throwable;

/**
 * The EU VIES REST service: GET {url}/ms/{prefix}/vat/{number}.
 *
 * Only the VAT number leaves the platform (no name, no e-mail). Every answer that is
 * not a clear yes or no (timeouts, "MS_UNAVAILABLE", HTTP errors) is Unavailable:
 * a VIES outage must never turn a real company into an "invalid" one.
 */
final class ViesVatNumberChecker implements VatNumberChecker
{
    public function __construct(private readonly Http $http, private readonly string $url, private readonly int $timeoutSeconds) {}

    public function check(string $vatNumber): VatCheckResult
    {
        if (! VatNumber::hasValidFormat($vatNumber)) {
            return VatCheckResult::Invalid;   // no need to ask VIES about a typo
        }

        try {
            $response = $this->http->timeout($this->timeoutSeconds)->acceptJson()
                ->get(sprintf('%s/ms/%s/vat/%s', rtrim($this->url, '/'), VatNumber::prefix($vatNumber), VatNumber::body($vatNumber)));
        } catch (Throwable) {
            return VatCheckResult::Unavailable;
        }

        if (! $response->successful()) {
            return VatCheckResult::Unavailable;
        }

        return match ($response->json('userError')) {
            'VALID' => VatCheckResult::Valid,
            'INVALID' => VatCheckResult::Invalid,
            default => match ($response->json('isValid')) {
                true => VatCheckResult::Valid,
                default => VatCheckResult::Unavailable,
            },
        };
    }
}
