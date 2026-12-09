<?php

namespace App\Policies;

/** Social post drafts: marketing (and admin). */
class SocialPostPolicy extends StaffPolicy
{
    protected function area(): string
    {
        return 'social';
    }
}
