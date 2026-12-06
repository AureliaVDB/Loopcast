<?php

namespace App\Policies;

/** The catalogue: content manages, every other staff role may look things up. */
class CoursePolicy extends StaffPolicy
{
    protected function area(): string
    {
        return 'courses';
    }
}
