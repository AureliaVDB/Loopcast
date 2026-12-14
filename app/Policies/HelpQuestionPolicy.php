<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Questions to Ask LoopCasts: the support team reads them (they are customer questions). Nobody edits them. */
class HelpQuestionPolicy extends StaffPolicy
{
    protected function area(): string
    {
        return 'support';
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
