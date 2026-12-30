<?php

namespace App\Models;

use App\Enums\AssistantActionStatus;
use App\Enums\AssistantActionType;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;

/**
 * An action the staff AI assistant asked for. Nothing happens until a staff member approves it in the panel.
 *
 * @property int $id
 * @property AssistantActionType $type
 * @property AssistantActionStatus $status
 * @property string $target_type
 * @property int $target_id
 * @property ?int $customer_id
 * @property ?array<string, mixed> $params
 * @property string $reason
 * @property int $requested_by
 * @property ?int $decided_by
 * @property ?Carbon $decided_at
 * @property ?string $result
 * @property Carbon $expires_at
 * @property Carbon $created_at
 * @property-read Model|null $target
 * @property-read ?Customer $customer
 * @property-read User $requester
 * @property-read ?User $decider
 */
#[Fillable(['type', 'status', 'target_type', 'target_id', 'customer_id', 'params', 'reason', 'requested_by', 'decided_by', 'decided_at', 'result', 'expires_at'])]
class AssistantAction extends Model
{
    use Audited;

    protected $attributes = ['status' => 'pending'];

    /** The audit log keeps who asked, who decided and what happened; not the reason the AI wrote (it may name the customer). */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['type', 'status', 'target_type', 'target_id', 'customer_id', 'params', 'requested_by', 'decided_by', 'result'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    protected function casts(): array
    {
        return [
            'type' => AssistantActionType::class,
            'status' => AssistantActionStatus::class,
            'params' => 'array',
            'decided_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /** @return MorphTo<Model, $this> */
    public function target(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** Still waiting, and not too old to approve. */
    public function isWaiting(): bool
    {
        return $this->status === AssistantActionStatus::Pending && $this->expires_at->isFuture();
    }

    /** The status a person should see: a pending action past its time shows as expired. */
    public function shownStatus(): AssistantActionStatus
    {
        return $this->status === AssistantActionStatus::Pending && ! $this->isWaiting() ? AssistantActionStatus::Expired : $this->status;
    }

    /** @param Builder<AssistantAction> $query */
    public function scopeWaiting(Builder $query): void
    {
        $query->where('status', AssistantActionStatus::Pending)->where('expires_at', '>', now());
    }
}
