<?php

namespace App\Services\Ai;

/**
 * One request to the model. "system" is ours (instructions); "input" is the data to work on,
 * which may be untrusted (a customer's mail): drivers must send it as data, never merge it
 * into the instructions.
 */
final readonly class AiPrompt
{
    public function __construct(
        public string $purpose,          // short label for logs and costs: "ticket-classify"
        public string $system,
        public string $input,
        public AiModel $model = AiModel::Small,
        public int $maxTokens = 300,
    ) {}
}
