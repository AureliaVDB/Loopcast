<?php

namespace App\Policies;

use App\Enums\AutomationEventStatus;
use App\Models\AutomationEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** The outbox to n8n: admin and the developer see it; admin can send a failed event again. */
class AutomationEventPolicy extends StaffPolicy
{
    protected function area(): string
    {
        return 'automation';
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Model $record): bool
    {
        return false;
    }

    public function retry(User $user, AutomationEvent $event): bool
    {
        return $event->status === AutomationEventStatus::Failed && $this->canManage($user);
    }
}
