<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** The billing mails: finance and admin can see them (they are about invoices). Only the billing round makes them. */
class BillingNoticePolicy extends StaffPolicy
{
    protected function area(): string
    {
        return 'invoices';
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Model $record): bool
    {
        return false;
    }
}
