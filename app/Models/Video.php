<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Database\Factories\VideoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One lesson video of a course; the file lives in MinIO.
 *
 * @property int $id
 * @property int $course_id
 * @property int $position
 * @property string $title
 * @property ?string $summary what the lesson shows, for the social post drafts
 * @property ?int $duration_seconds
 * @property ?string $storage_path
 * @property ?string $legacy_vimeo_id
 * @property bool $has_captions
 * @property ?Carbon $published_at
 * @property-read Course $course
 */
#[Fillable(['course_id', 'position', 'title', 'summary', 'duration_seconds', 'storage_path', 'legacy_vimeo_id', 'has_captions', 'published_at'])]
class Video extends Model
{
    /** @use HasFactory<VideoFactory> */
    use Audited, HasFactory;

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'duration_seconds' => 'integer',
            'has_captions' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return HasMany<SocialPost, $this> */
    public function socialPosts(): HasMany
    {
        return $this->hasMany(SocialPost::class);
    }
}
