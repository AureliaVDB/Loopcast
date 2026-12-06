<?php

namespace App\Policies;

use App\Models\User;

/**
 * Logins (staff and customers) and their roles: admin only (users.manage).
 * An admin cannot lock themselves out: no disabling or changing the roles of your own account.
 */
class UserPolicy extends StaffPolicy
{
    protected function area(): string
    {
        return 'users';
    }

    /** May $user change the roles and the disabled flag of $record? */
    public function changeAccess(User $user, User $record): bool
    {
        return $this->canManage($user) && $user->isNot($record);
    }
}
