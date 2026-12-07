<?php

namespace App\Services\Ai;

/**
 * The one door to a language model. Every AI step in the platform goes through here, so
 * the rules hold in one place:
 * - text in, text out: no tools, no function calling. Inputs can be customer-written
 *   (support mails), and such text must never be able to make the model do things;
 * - callers send as little personal data as possible (App\Services\Ai\PiiMasker);
 * - nothing a model writes reaches a customer without a person approving it.
 *
 * Drivers (config loopcast.ai_driver): fake (default, tests, CI: no key, no network) and
 * claude (ClaudeAiClient, the Anthropic API).
 */
interface AiClient
{
    public function complete(AiPrompt $prompt): string;
}
