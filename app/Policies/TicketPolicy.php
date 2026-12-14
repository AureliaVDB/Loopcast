<?php

namespace App\Policies;

use App\Models\User;

/**
 * Support tickets: support, finance and admin work on them (App\Enums\Role). Tickets are
 * never created in the panel: they come from mail. They leave through retention, a GDPR
 * erasure, or, for spam only, "Delete all spam" (App\Services\Support\SpamTickets).
 */
class TicketPolicy extends StaffPolicy
{
    protected function area(): string
    {
        return 'support';
    }

    public function create(User $user): bool
    {
        return false;
    }

    /** Emptying the spam folder: whoever may work on tickets. A single ticket is still never deleted. */
    public function deleteSpam(User $user): bool
    {
        return $this->canManage($user);
    }
}
