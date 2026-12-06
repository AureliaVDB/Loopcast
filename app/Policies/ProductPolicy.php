<?php

namespace App\Policies;

/** Products and prices: admin manages, finance views. */
class ProductPolicy extends StaffPolicy
{
    protected function area(): string
    {
        return 'products';
    }
}
