<?php

namespace App\Services\Ai;

/** Which model size a step needs. The model ids are in config/loopcast.php (ai.models). */
enum AiModel: string
{
    case Small = 'small';   // classification: fast and cheap (Haiku)
    case Large = 'large';   // writing, the customer help agent (Sonnet)

    public function id(): string
    {
        return (string) config("loopcast.ai.models.{$this->value}");
    }
}
