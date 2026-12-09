<?php

namespace App\Services\Ai;

use Anthropic\Client;
use Anthropic\Messages\TextBlock;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Facades\Log;
use Psr\Http\Client\ClientInterface;
use RuntimeException;

/**
 * AI_DRIVER=claude: the Anthropic API, through the official PHP SDK.
 *
 * - The instructions go in "system"; the input (maybe a customer's mail) only as the user
 *   message. It is data, never part of the instructions.
 * - No tools are ever sent, so a model answer cannot start an action.
 * - Short timeout and one retry: a support mail must not wait long (writing steps get longer).
 *   A failure throws, and every caller falls back to its rules.
 * - The log line has the purpose, the model and the token counts (for costs), never the text.
 */
final class ClaudeAiClient implements AiClient
{
    /** @param  Client  $large  the same API with a longer timeout, for the writing steps */
    public function __construct(private readonly Client $client, private readonly ?Client $large = null) {}

    /** @param  ClientInterface|null  $http  only for tests: a fake HTTP client */
    public static function fromConfig(?ClientInterface $http = null): self
    {
        $key = (string) config('services.anthropic.key');
        if ($key === '') {
            throw new RuntimeException('AI_DRIVER=claude needs ANTHROPIC_API_KEY in .env.');
        }

        // The SDK leaves the timeout to the HTTP transport, so each timeout gets its own client.
        $make = fn (float $timeout) => new Client(apiKey: $key, requestOptions: [
            'transporter' => $http ?? new GuzzleClient(['timeout' => $timeout]),
            'maxRetries' => (int) config('loopcast.ai.retries'),
        ]);

        return new self($make((float) config('loopcast.ai.timeout')), $make((float) config('loopcast.ai.timeout_large')));
    }

    public function complete(AiPrompt $prompt): string
    {
        $started = hrtime(true);

        $client = $prompt->model === AiModel::Large && $this->large !== null ? $this->large : $this->client;
        $message = $client->messages->create(
            maxTokens: $prompt->maxTokens,
            messages: [['role' => 'user', 'content' => $prompt->input]],
            model: $prompt->model->id(),
            system: $prompt->system,
            // A one-word label needs no reasoning, and thinking would use up the few output tokens.
            // Haiku accepts "disabled"; the larger model keeps its default.
            thinking: $prompt->model === AiModel::Small ? ['type' => 'disabled'] : null,
        );

        Log::info('AI call', [
            'purpose' => $prompt->purpose,
            'model' => $message->model,
            'input_tokens' => $message->usage->inputTokens,
            'output_tokens' => $message->usage->outputTokens,
            'stop_reason' => $message->stopReason,
            'ms' => intdiv(hrtime(true) - $started, 1_000_000),
        ]);

        if ($message->stopReason === 'refusal') {
            throw new RuntimeException("The model declined the request ({$prompt->purpose}).");
        }

        $text = '';
        foreach ($message->content as $block) {
            if ($block instanceof TextBlock) {
                $text .= $block->text;
            }
        }

        return trim($text);
    }
}
