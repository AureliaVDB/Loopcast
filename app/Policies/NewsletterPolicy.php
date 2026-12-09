<?php

namespace App\Policies;

use App\Models\Newsletter;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Newsletters: marketing and admin. Only a draft can be changed; a sent newsletter is a record. */
class NewsletterPolicy extends StaffPolicy
{
    protected function area(): string
    {
        return 'newsletter';
    }

    public function update(User $user, Model $record): bool
    {
        return $this->canManage($user) && $record instanceof Newsletter && $record->isEditable();
    }

    /** Test mail, approve, cancel. */
    public function send(User $user): bool
    {
        return $this->canManage($user);
    }
}
