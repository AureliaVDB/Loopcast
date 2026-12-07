<?php

namespace App\Services\Access;

use App\Enums\CourseStatus;
use App\Enums\Role;
use App\Enums\SubscriptionStatus;
use App\Models\Course;
use App\Models\CoursePurchase;
use App\Models\Subscription;
use App\Models\SubscriptionSeat;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Who may watch what, decided at the moment of asking.
 *
 * The end date is checked here, not only by the nightly expiry: a subscription that ended
 * yesterday stops working today, even if nobody (or no workflow) changed its status yet.
 * That is the fix for the ~120 expired logins that kept working in the old site.
 *
 * - a valid subscription (monthly, yearly, or the team licence of its owner) opens every published course
 * - an active seat on a valid team licence does the same for the seat holder
 * - a single-course purchase opens that course, for life
 * - staff may watch published courses (support checks "video won't play"); admin and content also drafts
 */
final class Access
{
    public function canWatch(?User $user, Course $course): bool
    {
        if ($user === null || $user->disabled_at !== null) {
            return false;
        }

        if ($user->hasAnyRole([Role::Admin->value, Role::Content->value])) {
            return true;
        }

        if ($course->status !== CourseStatus::Published) {
            return false;
        }

        if ($user->isStaff() || $this->hasAllCourses($user)) {
            return true;
        }

        return $user->customer !== null
            && CoursePurchase::where('customer_id', $user->customer->id)->where('course_id', $course->id)->exists();
    }

    /** A subscription or a team seat: every published course. */
    public function hasAllCourses(User $user): bool
    {
        return $this->subscriptions($user)->exists() || $this->seats($user)->exists();
    }

    /** @return Collection<int, Subscription> valid subscriptions the user owns or holds a seat on */
    public function activeSubscriptions(User $user): Collection
    {
        $owned = $this->subscriptions($user)->with('product')->get();
        $seated = Subscription::query()->whereIn('id', $this->seats($user)->select('subscription_id'))->with('product')->get();

        return $owned->merge($seated)->unique('id')->values();
    }

    /** @return Builder<Subscription> */
    private function subscriptions(User $user): Builder
    {
        return self::valid(Subscription::query()->whereHas('customer', fn (Builder $q) => $q->where('user_id', $user->id)));
    }

    /** @return Builder<SubscriptionSeat> */
    private function seats(User $user): Builder
    {
        return SubscriptionSeat::query()
            ->whereNull('removed_on')
            ->where(fn (Builder $q) => $q->where('user_id', $user->id)->orWhere('email', $user->email))
            ->whereHas('subscription', fn (Builder $q) => self::valid($q));
    }

    /**
     * Active, and not past its end date. A null end date only exists on imported subscriptions
     * whose paid-until date was unknown; the import already decided those are active.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function valid(Builder $query): Builder
    {
        $today = today()->toDateString();

        // grace_until: a renewal invoice is still within its term (monthly), or a team gets 14 days (App\Services\Billing\BillingRun)
        return $query->where('status', SubscriptionStatus::Active)
            ->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $today)->orWhere('grace_until', '>=', $today));
    }
}
