<?php

namespace App\Policies;

/** Subscriptions and team licences: support manages, finance views. */
class SubscriptionPolicy extends StaffPolicy
{
    protected function area(): string
    {
        return 'subscriptions';
    }
}
