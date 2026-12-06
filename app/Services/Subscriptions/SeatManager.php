<?php

namespace App\Services\Subscriptions;

use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Models\SubscriptionSeat;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Named seats of a team licence (were names in an Excel cell comment).
 * Used by support in the staff panel now, and by the team owner on the customer side later.
 */
final class SeatManager
{
    /** @throws DomainException with a message for the person who tried */
    public function add(Subscription $licence, string $email, ?string $name = null): SubscriptionSeat
    {
        $email = mb_strtolower(trim($email));

        return DB::transaction(function () use ($licence, $email, $name) {
            // lock the licence row: two people adding the last seat at the same time get one seat, not two
            $licence = Subscription::lockForUpdate()->findOrFail($licence->id);

            if ($licence->status !== SubscriptionStatus::Active) {
                throw new DomainException('Seats can only be added to an active licence.');
            }

            $active = $licence->seatAssignments()->whereNull('removed_on');

            if ((clone $active)->where('email', $email)->exists()) {
                throw new DomainException("{$email} already has a seat on this licence.");
            }

            if ($active->count() >= $licence->seats) {
                throw new DomainException("All {$licence->seats} seats are in use. Remove a seat first, or upgrade the licence.");
            }

            return $licence->seatAssignments()->create([
                'email' => $email,
                'name' => $name,
                'user_id' => User::where('email', $email)->value('id'),
                'added_on' => today(),
            ]);
        });
    }

    /** The seat stays as history; the person loses access from today. */
    public function remove(SubscriptionSeat $seat): void
    {
        if ($seat->removed_on === null) {
            $seat->update(['removed_on' => today()]);
        }
    }
}
