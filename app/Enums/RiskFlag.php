<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Why a support mail looks like an attack (App\Services\Support\RiskScanner). Any flag means:
 * no receipt, no draft, never sent to the AI; a person looks at it first.
 * The handbook: "the inboxes include phishing and manipulation attempts".
 */
enum RiskFlag: string implements HasLabel
{
    case PromptInjection = 'prompt_injection';         // text that tries to give orders to an AI assistant
    case CredentialRedirect = 'credential_redirect';   // "send the new password to this other address"
    case Impersonation = 'impersonation';              // a sender or link that pretends to be LoopCasts
    case PaymentPressure = 'payment_pressure';         // "pay within 24h or ...": a fake invoice

    public function getLabel(): string
    {
        return match ($this) {
            self::PromptInjection => 'Instructions aimed at an AI',
            self::CredentialRedirect => 'Login or password to another address',
            self::Impersonation => 'Pretends to be LoopCasts',
            self::PaymentPressure => 'Payment pressure (fake invoice?)',
        };
    }

    public function advice(): string
    {
        return match ($this) {
            self::PromptInjection => 'Do not paste this mail into ChatGPT or any AI tool. Answer the real question by hand, if there is one.',
            self::CredentialRedirect => 'Never send a login or password to another address. The customer can use "Forgot password": the link only goes to the address on the account.',
            self::Impersonation => 'Do not click the link. Our own domains are loopcasts.test / loopcast.ddev.site.',
            self::PaymentPressure => 'Do not pay. Check real supplier invoices in the bank app or with the supplier directly.',
        };
    }
}
