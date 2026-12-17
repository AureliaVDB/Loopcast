<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * A daily ceiling on AI calls (AI_DAILY_LIMIT), around the real driver. Above it every call
 * fails, and every AI step already falls back to its rules or fixed texts: the platform keeps
 * working, it only stops spending. It guards the API budget against a loop, a flood of mail
 * or a simulator left running.
 */
final class LimitedAiClient implements AiClient
{
    public function __construct(private AiClient $inner, private int $dailyLimit) {}

    public static function usedToday(): int
    {
        return (int) Cache::get(self::key(), 0);
    }

    public function complete(AiPrompt $prompt): string
    {
        Cache::add(self::key(), 0, now()->addDays(2));
        $used = (int) Cache::increment(self::key());

        if ($used > $this->dailyLimit) {
            if ($used === $this->dailyLimit + 1) {
                Log::warning('Daily AI limit reached: AI steps use their fallback until midnight', ['limit' => $this->dailyLimit]);
            }

            throw new RuntimeException("Daily AI limit of {$this->dailyLimit} calls reached ({$prompt->purpose}).");
        }

        return $this->inner->complete($prompt);
    }

    private static function key(): string
    {
        return 'ai-calls:'.now()->toDateString();
    }
}
