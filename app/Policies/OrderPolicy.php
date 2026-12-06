<?php

namespace App\Policies;

use App\Models\User;

/** Orders come from the checkout (or the legacy import): staff never create one by hand. */
class OrderPolicy extends StaffPolicy
{
    protected function area(): string
    {
        return 'orders';
    }

    public function create(User $user): bool
    {
        return false;
    }
}
