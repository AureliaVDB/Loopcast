<?php

namespace App\Policies;

use App\Models\User;

/**
 * Support tickets: support, finance and admin work on them (App\Enums\Role). Tickets are
 * never created or deleted in the panel: they come from mail and leave through retention
 * or a GDPR erasure.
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
}
