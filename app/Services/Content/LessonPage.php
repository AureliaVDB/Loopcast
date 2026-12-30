<?php

namespace App\Services\Content;

use Illuminate\Support\Str;

/** What the lesson writer suggests; content staff check it before it is saved. */
final readonly class LessonPage
{
    public const FROM_AI = 'ai';

    public const FROM_TEMPLATE = 'template';

    public const MAX_CHAPTERS = 12;

    public const MAX_CHAPTER_LENGTH = 120;

    /** @param  list<string>  $chapters */
    public function __construct(
        public string $summary,
        public string $description,
        public array $chapters,
        public string $tools,
        public string $source,
    ) {}

    /**
     * Chapters typed one per line in the panel, back to a list: no empty lines, no bullets.
     *
     * @return list<string>
     */
    public static function lines(?string $text): array
    {
        return collect(preg_split('/\R/', (string) $text) ?: [])
            ->map(fn (string $line) => trim((string) preg_replace('/^\s*(?:[-*•]|\d+[.)])\s*/u', '', $line)))
            ->filter(fn (string $line) => $line !== '')
            ->map(fn (string $line) => Str::limit($line, self::MAX_CHAPTER_LENGTH, ''))
            ->take(self::MAX_CHAPTERS)
            ->values()
            ->all();
    }
}
