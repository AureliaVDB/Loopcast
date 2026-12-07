<?php

namespace App\Models;

use App\Enums\AutomationRunStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * What an n8n workflow reported: a finished run, or (from the error workflow) a failure.
 *
 * @property int $id
 * @property string $workflow
 * @property ?string $execution_id
 * @property AutomationRunStatus $status
 * @property ?int $automation_event_id
 * @property ?string $node
 * @property ?string $message
 * @property ?int $token_id
 * @property Carbon $created_at
 * @property-read ?AutomationEvent $event
 */
#[Fillable(['workflow', 'execution_id', 'status', 'automation_event_id', 'node', 'message', 'token_id'])]
class AutomationRun extends Model
{
    protected function casts(): array
    {
        return ['status' => AutomationRunStatus::class];
    }

    /** @return BelongsTo<AutomationEvent, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(AutomationEvent::class, 'automation_event_id');
    }
}
