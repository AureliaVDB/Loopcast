<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * The newsletter list: marketing and admin, and support too, because "please take me off the list"
 * replies arrive as support tickets. Nobody adds an address by hand: consent comes from the person.
 */
class SubscriberPolicy extends StaffPolicy
{
    protected function area(): string
    {
        return 'newsletter';
    }

    public function viewAny(User $user): bool
    {
        return parent::viewAny($user) || $this->support($user);
    }

    public function view(User $user, Model $record): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    /** Unsubscribe only. */
    public function update(User $user, Model $record): bool
    {
        return $this->canManage($user) || $this->support($user);
    }

    private function support(User $user): bool
    {
        return $user->isStaff() && $user->can('support.manage');
    }
}
