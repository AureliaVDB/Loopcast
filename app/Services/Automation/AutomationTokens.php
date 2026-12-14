<?php

namespace App\Services\Automation;

use App\Models\User;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Laravel\Sanctum\NewAccessToken;

/**
 * n8n -> Laravel. Every workflow gets its own API token with only the abilities it needs, so a
 * leaked onboarding token cannot touch invoices. All tokens belong to one technical login
 * without roles or password: it can never open the panel or the website.
 *
 * Tokens expire after a year; `ddev n8n-setup` (or automation:credentials) replaces them.
 */
final class AutomationTokens
{
    public const USER_EMAIL = 'n8n@automation.loopcasts.internal';

    /** Workflow => abilities. A new workflow gets a new line here, with the least it needs. */
    public const WORKFLOWS = [
        'onboarding' => ['events:read', 'courses:read', 'runs:write'],   // workflow 1
        'billing' => ['billing:run', 'notices:read', 'notices:write', 'billing:read', 'runs:write'],   // workflow 2
        'support' => ['tickets:ingest'],                                  // workflow 3
        'social' => ['social:draft', 'runs:write'],                       // workflow 4
        'bank' => ['bank:import', 'runs:write'],                         // workflow 5
        'newsletter' => ['newsletter:send', 'runs:write'],               // workflow 6
        'monitoring' => ['health:read'],                                  // workflow 7
        'errors' => ['runs:write'],                                       // workflow 8
        'kpi' => ['reports:read', 'runs:write'],                         // workflow 9
    ];

    public static function user(): User
    {
        $user = User::firstOrCreate(['email' => self::USER_EMAIL], ['name' => 'n8n automation']);
        $user->syncRoles([]);   // never staff, never customer

        return $user;
    }

    /** A new token for the workflow; earlier tokens of that workflow stop working at once. */
    public function issue(string $workflow): NewAccessToken
    {
        $abilities = self::WORKFLOWS[$workflow] ?? throw new InvalidArgumentException("Unknown workflow {$workflow}.");
        $user = self::user();
        $user->tokens()->where('name', "n8n:{$workflow}")->delete();

        return $user->createToken("n8n:{$workflow}", $abilities, now()->addYear());
    }

    /**
     * A short-lived token with the same abilities as the workflow's, for calling the API by hand (Bruno).
     * Named "try:<workflow>", so n8n's own token keeps working and the automation overview ignores it.
     */
    public function issueForTrying(string $workflow, int $minutes): NewAccessToken
    {
        $abilities = self::WORKFLOWS[$workflow] ?? throw new InvalidArgumentException("Unknown workflow {$workflow}.");
        $user = self::user();
        $user->tokens()->where('name', "try:{$workflow}")->delete();

        return $user->createToken("try:{$workflow}", $abilities, now()->addMinutes($minutes));
    }

    /** Ends every try-out token at once. Returns how many there were. */
    public function revokeTryTokens(): int
    {
        return self::user()->tokens()->where('name', 'like', 'try:%')->delete();
    }

    public static function newWebhookSecret(): string
    {
        return Str::random(48);
    }
}
