<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Where a viewer stopped in a video, and whether they finished it.
 * Not audited: it changes every few seconds while watching and is not a staff change.
 *
 * @property int $id
 * @property int $user_id
 * @property int $video_id
 * @property int $position_seconds
 * @property ?Carbon $completed_at
 * @property ?Carbon $updated_at
 */
#[Fillable(['user_id', 'video_id', 'position_seconds', 'completed_at'])]
class VideoProgress extends Model
{
    protected $table = 'video_progress';

    protected function casts(): array
    {
        return ['position_seconds' => 'integer', 'completed_at' => 'datetime'];
    }

    /** @return BelongsTo<Video, $this> */
    public function video(): BelongsTo
    {
        return $this->belongsTo(Video::class);
    }
}
