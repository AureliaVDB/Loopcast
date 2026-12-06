<?php

namespace App\Policies;

/** Lesson videos: same rules as their course. */
class VideoPolicy extends StaffPolicy
{
    protected function area(): string
    {
        return 'courses';
    }
}
