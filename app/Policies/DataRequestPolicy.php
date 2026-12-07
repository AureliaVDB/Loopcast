<?php

namespace App\Policies;

use App\Enums\DataRequestStatus;
use App\Enums\DataRequestType;
use App\Models\DataRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * GDPR requests: customer staff (support, finance, admin) see them and can reject one with a reason.
 * Erasing personal data cannot be undone, so only a role that manages logins may do it (admin).
 * Requests come from customers; staff never create or edit them by hand.
 */
class DataRequestPolicy extends StaffPolicy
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

    public function erase(User $user, DataRequest $request): bool
    {
        return $this->isOpenErasure($request) && $user->isStaff() && $user->can('users.manage');
    }

    public function reject(User $user, DataRequest $request): bool
    {
        return $this->isOpenErasure($request) && $this->canManage($user);
    }

    private function isOpenErasure(DataRequest $request): bool
    {
        return $request->type === DataRequestType::Erasure && $request->status === DataRequestStatus::Open;
    }
}
