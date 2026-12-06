<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Single-course purchases: shown on the customer, created only by an order. */
class CoursePurchasePolicy extends StaffPolicy
{
    protected function area(): string
    {
        return 'customers';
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
