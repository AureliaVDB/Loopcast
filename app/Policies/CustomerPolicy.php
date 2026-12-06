<?php

namespace App\Policies;

/** A customer (billing party): finance and support. */
class CustomerPolicy extends StaffPolicy
{
    protected function area(): string
    {
        return 'customers';
    }
}
