<?php

namespace App\Models;

use App\Enums\DataRequestStatus;
use App\Enums\DataRequestType;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A GDPR request, and how it was handled (the record the GDPR register points to).
 *
 * @property int $id
 * @property ?int $user_id
 * @property DataRequestType $type
 * @property DataRequestStatus $status
 * @property ?string $reason
 * @property ?int $handled_by
 * @property ?Carbon $handled_at
 * @property ?string $outcome
 * @property Carbon $created_at
 * @property-read ?User $user
 * @property-read ?User $handler
 */
#[Fillable(['user_id', 'type', 'status', 'reason', 'handled_by', 'handled_at', 'outcome'])]
class DataRequest extends Model
{
    use Audited;

    protected $attributes = ['status' => 'open'];

    protected function casts(): array
    {
        return ['type' => DataRequestType::class, 'status' => DataRequestStatus::class, 'handled_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
