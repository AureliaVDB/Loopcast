<?php

namespace App\Policies;

use App\Enums\AssistantActionType;
use App\Models\AssistantAction;
use App\Models\User;

/**
 * Requests from the staff AI assistant. A staff member sees and decides the kinds of request their role
 * could also do by hand. Requests only come from the assistant: never created, edited or deleted here.
 */
class AssistantActionPolicy
{
    public function viewAny(User $user): bool
    {
        return AssistantActionType::allowedFor($user) !== [];
    }

    public function view(User $user, AssistantAction $action): bool
    {
        return $action->type->allows($user);
    }

    public function decide(User $user, AssistantAction $action): bool
    {
        return $action->isWaiting() && $action->type->allows($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, AssistantAction $action): bool
    {
        return false;
    }

    public function delete(User $user, AssistantAction $action): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
