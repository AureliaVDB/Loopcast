<?php

namespace App\Models;

use App\Enums\AutomationEventStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * One domain event waiting for, or sent to, n8n (the outbox). Holds no personal data:
 * n8n fetches the details with GET /api/events/{uuid}.
 *
 * @property int $id
 * @property string $uuid
 * @property string $type
 * @property string $subject_type
 * @property int $subject_id
 * @property AutomationEventStatus $status
 * @property int $attempts
 * @property ?Carbon $next_attempt_at
 * @property ?string $last_error
 * @property ?Carbon $delivered_at
 * @property ?Carbon $processed_at
 * @property Carbon $created_at
 * @property-read ?Model $subject
 */
#[Fillable(['type', 'subject_type', 'subject_id', 'status', 'attempts', 'next_attempt_at', 'last_error', 'delivered_at', 'processed_at'])]
class AutomationEvent extends Model
{
    protected $attributes = ['status' => 'pending', 'attempts' => 0];

    protected static function booted(): void
    {
        static::creating(fn (AutomationEvent $event) => $event->uuid ??= (string) Str::uuid());
    }

    protected function casts(): array
    {
        return [
            'status' => AutomationEventStatus::class,
            'next_attempt_at' => 'datetime',
            'delivered_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return HasMany<AutomationRun, $this> */
    public function runs(): HasMany
    {
        return $this->hasMany(AutomationRun::class);
    }
}
