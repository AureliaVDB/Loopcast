<?php

namespace App\Services\Privacy;

use App\Enums\DataRequestStatus;
use App\Enums\DataRequestType;
use App\Enums\SubscriptionStatus;
use App\Mail\DataRequestHandled;
use App\Models\Customer;
use App\Models\DataRequest;
use App\Models\Order;
use App\Models\Subscription;
use App\Models\SubscriptionSeat;
use App\Models\User;
use App\Models\VideoProgress;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Spatie\Activitylog\Models\Activity;

/**
 * GDPR right to erasure (article 17), as far as the law allows.
 *
 * Removed or replaced by "erased-..." placeholders: the login, name, e-mail, address,
 * company, VAT and PO number, team seats, viewing progress, open sessions, reset tokens,
 * staff remarks on orders, and the old values of all of these in the audit log.
 *
 * Kept: invoices (with their billing snapshot) and the bank payments that settle them.
 * Belgian accounting law requires 7 years; that legal obligation (article 17(3)(b)) is
 * the reason. Orders and subscriptions stay as anonymous rows, so revenue figures stay right.
 *
 * The audit log is not switched off for nothing: the erasure itself is logged, with who
 * did it and counts only, never the erased values.
 */
final class Anonymiser
{
    public function erase(DataRequest $request, User $staff, ?string $note = null): DataRequest
    {
        if ($request->type !== DataRequestType::Erasure || $request->status !== DataRequestStatus::Open) {
            throw new DomainException('Only an open erasure request can be carried out.');
        }

        $user = $request->user;
        if ($user === null) {
            throw new DomainException('The login of this request no longer exists.');
        }
        if ($user->isStaff()) {
            throw new DomainException('This is a staff login: remove its roles first, then erase.');
        }

        $address = $user->email;   // the only moment we still know where to send the confirmation

        $counts = DB::transaction(function () use ($user) {
            activity()->disableLogging();   // otherwise the log would keep a copy of every erased value

            try {
                return $this->anonymise($user);
            } finally {
                activity()->enableLogging();
            }
        });

        $request->update([
            'status' => DataRequestStatus::Done,
            'handled_by' => $staff->id,
            'handled_at' => now(),
            'outcome' => trim('Personal data erased; invoices and payments kept 7 years (legal obligation). '.($note ?? '')),
        ]);

        activity('privacy')->performedOn($request)->causedBy($staff)->withProperties(['counts' => $counts])->log('personal data erased');

        Mail::to($address)->send(new DataRequestHandled($request));

        return $request;
    }

    /** @return array<string, int> */
    private function anonymise(User $user): array
    {
        $oldEmail = $user->email;
        $customer = $user->customer;
        $placeholder = fn (string $kind, int $id) => "erased-{$kind}-{$id}@erased.invalid";

        $seats = SubscriptionSeat::where('user_id', $user->id)->orWhere('email', $oldEmail)->get();
        foreach ($seats as $seat) {
            $seat->forceFill(['email' => $placeholder('seat', $seat->id), 'name' => null, 'user_id' => null, 'removed_on' => $seat->removed_on ?? today()])->save();
        }

        $orderIds = collect();
        if ($customer !== null) {
            $orderIds = Order::where('customer_id', $customer->id)->pluck('id');
            Order::whereIn('id', $orderIds)->update(['remark' => null]);
            Subscription::where('customer_id', $customer->id)->where('status', SubscriptionStatus::Active)
                ->update(['status' => SubscriptionStatus::Cancelled, 'cancelled_at' => now()]);

            $customer->forceFill([
                'email' => $placeholder('customer', $customer->id), 'name' => null, 'company' => null,
                'vat_number' => null, 'vat_valid' => null, 'vat_checked_at' => null,
                'street' => null, 'postal_code' => null, 'city' => null, 'po_number' => null,
            ])->save();
        }

        $progress = VideoProgress::where('user_id', $user->id)->delete();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        DB::table('password_reset_tokens')->where('email', $oldEmail)->delete();

        $user->syncRoles([]);
        $user->forceFill([
            'email' => $placeholder('user', $user->id), 'name' => null, 'password' => null,
            'legacy_password_md5' => null, 'remember_token' => null, 'disabled_at' => now(),
        ])->save();

        // Old values in the audit log (e.g. "address changed from ... to ...") are personal data too.
        $logged = Activity::query()
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('subject_type', User::class)->where('subject_id', $user->id))
                ->when($customer !== null, fn ($q) => $q->orWhere(fn ($q) => $q->where('subject_type', Customer::class)->where('subject_id', $customer?->id)))
                ->orWhere(fn ($q) => $q->where('subject_type', SubscriptionSeat::class)->whereIn('subject_id', $seats->pluck('id')))
                ->orWhere(fn ($q) => $q->where('subject_type', Order::class)->whereIn('subject_id', $orderIds)))
            ->update(['properties' => json_encode(['erased' => true])]);

        return ['seats' => $seats->count(), 'orders' => $orderIds->count(), 'progress' => $progress, 'audit_entries' => $logged];
    }
}
