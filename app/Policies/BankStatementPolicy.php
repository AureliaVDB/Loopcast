<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Uploaded bank statements: whoever may see payments. Uploading is an action on the Payments page. */
class BankStatementPolicy extends StaffPolicy
{
    protected function area(): string
    {
        return 'payments';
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
