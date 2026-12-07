<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** What n8n reported. Read-only: only n8n writes runs, through the API. */
class AutomationRunPolicy extends StaffPolicy
{
    protected function area(): string
    {
        return 'automation';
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
