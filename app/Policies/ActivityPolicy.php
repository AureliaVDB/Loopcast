<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** The audit log: admin only, read-only. Nobody edits history. */
class ActivityPolicy extends StaffPolicy
{
    protected function area(): string
    {
        return 'audit';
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
