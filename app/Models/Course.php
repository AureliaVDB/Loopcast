<?php

namespace App\Models;

use App\Enums\CourseLevel;
use App\Enums\CourseStatus;
use App\Models\Concerns\Audited;
use Database\Factories\CourseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A course in the single catalogue.
 *
 * @property int $id
 * @property string $slug
 * @property string $title
 * @property ?CourseLevel $level
 * @property CourseStatus $status
 * @property ?Carbon $published_on
 * @property int $single_price_cents
 * @property ?string $description
 */
#[Fillable(['slug', 'title', 'level', 'status', 'published_on', 'single_price_cents', 'description'])]
class Course extends Model
{
    /** @use HasFactory<CourseFactory> */
    use Audited, HasFactory;

    protected function casts(): array
    {
        return [
            'level' => CourseLevel::class,
            'status' => CourseStatus::class,
            'published_on' => 'date',
            'single_price_cents' => 'integer',
        ];
    }

    /** @return HasMany<Video, $this> */
    public function videos(): HasMany
    {
        return $this->hasMany(Video::class);
    }

    /** Total running time, computed from the videos (the catalogue had 1h20 / 55 min / ? ...). */
    public function totalDurationSeconds(): int
    {
        return (int) $this->videos()->sum('duration_seconds');
    }
}
