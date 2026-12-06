<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Shared rules for the staff panel. A subclass names its area ("customers", "invoices", ...);
 * the roles that hold "{area}.view" or "{area}.manage" are set in App\Enums\Role::permissions().
 *
 * Deleting is never allowed from the panel: invoices must be kept for 7 years, payments and
 * orders are evidence, and customers are removed through a GDPR anonymisation, not a delete.
 */
abstract class StaffPolicy
{
    abstract protected function area(): string;

    protected function canView(User $user): bool
    {
        return $user->isStaff() && $user->can($this->area().'.view');
    }

    protected function canManage(User $user): bool
    {
        return $user->isStaff() && $user->can($this->area().'.manage');
    }

    public function viewAny(User $user): bool
    {
        return $this->canView($user);
    }

    public function view(User $user, Model $record): bool
    {
        return $this->canView($user);
    }

    public function create(User $user): bool
    {
        return $this->canManage($user);
    }

    public function update(User $user, Model $record): bool
    {
        return $this->canManage($user);
    }

    public function delete(User $user, Model $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, Model $record): bool
    {
        return false;
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, Model $record): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function replicate(User $user, Model $record): bool
    {
        return false;
    }

    public function reorder(User $user): bool
    {
        return false;
    }
}
