<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Invoices are read-only in the panel: an issued invoice never changes (corrections go through a credit note, issued by the platform, not typed in). */
class InvoicePolicy extends StaffPolicy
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
