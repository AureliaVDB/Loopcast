<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A draft post about a new lesson, for one platform. Marketing edits it, copies it to the platform
 * by hand and marks it as posted: the platform never posts anything itself.
 *
 * @property int $id
 * @property int $video_id
 * @property ?int $automation_event_id
 * @property string $platform
 * @property string $text
 * @property string $source
 * @property string $status
 * @property bool $edited
 * @property ?Carbon $posted_at
 * @property ?int $posted_by
 * @property Carbon $created_at
 * @property-read Video $video
 * @property-read ?User $poster
 */
#[Fillable(['video_id', 'automation_event_id', 'platform', 'text', 'source', 'status', 'edited', 'posted_at', 'posted_by'])]
class SocialPost extends Model
{
    use Audited;

    public const DRAFT = 'draft';

    public const POSTED = 'posted';

    public const DISCARDED = 'discarded';

    public const FROM_AI = 'ai';

    public const FROM_TEMPLATE = 'template';

    /** Platform => [label, the most characters the post may have]. */
    public const PLATFORMS = [
        'linkedin' => ['LinkedIn', 1300],
        'x' => ['X', 280],
        'instagram' => ['Instagram', 2200],
        'youtube' => ['YouTube', 1000],
    ];

    protected function casts(): array
    {
        return [
            'edited' => 'boolean',
            'posted_at' => 'datetime',
        ];
    }

    public static function label(string $platform): string
    {
        return self::PLATFORMS[$platform][0] ?? $platform;
    }

    public static function limit(string $platform): int
    {
        return self::PLATFORMS[$platform][1] ?? 280;
    }

    /** @return BelongsTo<Video, $this> */
    public function video(): BelongsTo
    {
        return $this->belongsTo(Video::class);
    }

    /** @return BelongsTo<User, $this> */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }
}
