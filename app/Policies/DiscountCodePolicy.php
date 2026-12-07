<?php

namespace App\Policies;

/** Discount codes are part of the prices: admin manages them, finance and the developer see them. */
class DiscountCodePolicy extends StaffPolicy
{
    protected function area(): string
    {
        return 'products';
    }
}
