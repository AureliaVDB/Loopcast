<?php

namespace App\Services\Ai;

/**
 * Offline stand-in (AI_DRIVER=fake): no key, no network, always the same answer.
 * By default it answers with an empty string, so every AI step falls back to its rules.
 * Tests queue answers with respondWith() and read what was sent from $prompts.
 */
final class FakeAiClient implements AiClient
{
    /** @var list<AiPrompt> */
    public array $prompts = [];

    /** @var list<string> */
    private array $answers = [];

    public function respondWith(string ...$answers): self
    {
        $this->answers = array_values([...$this->answers, ...$answers]);

        return $this;
    }

    public function complete(AiPrompt $prompt): string
    {
        $this->prompts[] = $prompt;

        return array_shift($this->answers) ?? '';
    }
}
