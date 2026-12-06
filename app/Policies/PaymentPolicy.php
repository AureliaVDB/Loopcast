<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Payments come from the bank import or the payment provider. Staff only review the match (confirm, link, ignore). */
class PaymentPolicy extends StaffPolicy
{
    protected function area(): string
    {
        return 'payments';
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Model $record): bool
    {
        return false;
    }

    /** Confirm, re-link or ignore a bank match (human-in-the-loop). */
    public function review(User $user, Payment $payment): bool
    {
        return $this->canManage($user);
    }
}
