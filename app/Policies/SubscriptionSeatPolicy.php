<?php

namespace App\Policies;

/** Named seats of a team licence: whoever manages subscriptions. */
class SubscriptionSeatPolicy extends StaffPolicy
{
    protected function area(): string
    {
        return 'subscriptions';
    }
}
