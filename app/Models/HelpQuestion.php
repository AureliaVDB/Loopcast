<?php

namespace App\Models;

use App\Enums\TicketCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One question to "Ask LoopCasts" (App\Services\Help\HelpAssistant).
 *
 * @property TicketCategory $topic
 * @property ?string $language en, nl or fr when the AI recognised it
 * @property list<string> $course_slugs
 */
class HelpQuestion extends Model
{
    public const FROM_AI = 'ai';

    public const FROM_RULES = 'rules';

    protected $fillable = ['user_id', 'question', 'topic', 'answer', 'language', 'course_slugs', 'source', 'suggest_support', 'ticket_id', 'helpful'];

    protected function casts(): array
    {
        return [
            'topic' => TicketCategory::class,
            'course_slugs' => 'array',
            'suggest_support' => 'boolean',
            'helpful' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Ticket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }
}
