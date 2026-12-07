<?php

use App\Enums\DataRequestType;
use App\Enums\Role;
use App\Enums\SubscriptionStatus;
use App\Mail\InactiveAccountWarning;
use App\Models\Course;
use App\Models\CoursePurchase;
use App\Models\Customer;
use App\Models\DataRequest;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Privacy\RetentionPruner;
use Database\Seeders\ProductSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Mail::fake();
    $this->seed([RoleSeeder::class, ProductSeeder::class]);
    $this->now = Carbon::parse('2026-12-07 03:00');
});

function longGoneCustomer(string $email, array $userAttributes = []): Customer
{
    $fourYearsAgo = Carbon::parse('2022-11-01');
    $user = User::factory()->create(['email' => $email, 'last_login_at' => $fourYearsAgo, ...$userAttributes])->assignRole(Role::Customer->value);
    $customer = Customer::factory()->create(['user_id' => $user->id, 'email' => $email, 'created_at' => $fourYearsAgo]);
    Subscription::factory()->create([
        'customer_id' => $customer->id, 'product_id' => Product::where('code', 'yearly')->value('id'),
        'status' => SubscriptionStatus::Expired, 'starts_on' => '2022-01-01', 'ends_on' => '2022-12-31',
    ]);

    return $customer;
}

it('warns customers inactive for three years, then erases them 30 days later', function () {
    $gone = longGoneCustomer('gone@fixture.test');
    $lifetime = longGoneCustomer('lifetime@fixture.test');
    CoursePurchase::create(['customer_id' => $lifetime->id, 'course_id' => Course::factory()->create()->id]);   // lifetime access: kept
    $recentLogin = longGoneCustomer('back@fixture.test', ['last_login_at' => $this->now->copy()->subMonth()]);
    $staff = longGoneCustomer('staff@fixture.test');
    $staff->user->assignRole(Role::Support->value);

    $pruner = app(RetentionPruner::class);
    expect($pruner->run(dryRun: true, now: $this->now)['customers_warned'])->toBe(1);
    Mail::assertNothingSent();

    $pruner->run(now: $this->now);
    Mail::assertSent(InactiveAccountWarning::class, fn ($mail) => $mail->hasTo('gone@fixture.test') && $mail->eraseOn->isSameDay('2027-01-06'));
    Mail::assertSentCount(1);

    // 29 days later: nothing yet. 30 days: erased, and recorded as a handled request.
    expect($pruner->run(now: $this->now->copy()->addDays(29))['customers_erased'])->toBe(0);
    expect($pruner->run(now: $this->now->copy()->addDays(30))['customers_erased'])->toBe(1);

    expect($gone->fresh()->email)->toEndWith('@erased.invalid')
        ->and($gone->user->fresh()->disabled_at)->not->toBeNull()
        ->and(DataRequest::where('type', DataRequestType::Erasure)->sole()->reason)->toContain('Retention')
        ->and($lifetime->fresh()->email)->toBe('lifetime@fixture.test')
        ->and($recentLogin->fresh()->email)->toBe('back@fixture.test')
        ->and($staff->fresh()->email)->toBe('staff@fixture.test');
});

it('withdraws the warning when the customer comes back', function () {
    $customer = longGoneCustomer('returns@fixture.test');
    $pruner = app(RetentionPruner::class);
    $pruner->run(now: $this->now);
    expect($customer->fresh()->retention_warned_at)->not->toBeNull();

    $customer->user->update(['last_login_at' => $this->now->copy()->addDays(3)]);
    $result = $pruner->run(now: $this->now->copy()->addDays(31));

    expect($result['warnings_withdrawn'])->toBe(1)->and($result['customers_erased'])->toBe(0)
        ->and($customer->fresh()->retention_warned_at)->toBeNull();
});

it('deletes invoices and their payments only after the 7-year accounting period', function () {
    $old = Invoice::factory()->create(['issued_on' => '2018-06-01', 'legacy_ref' => 'old-1']);
    Payment::factory()->create(['invoice_id' => $old->id, 'booked_on' => '2018-06-10']);
    $kept = Invoice::factory()->create(['issued_on' => '2019-01-15', 'legacy_ref' => 'old-2']);   // 2019 + 7 = until end of 2026

    expect(app(RetentionPruner::class)->run(now: $this->now)['invoices_deleted'])->toBe(1);
    expect(Invoice::find($old->id))->toBeNull()
        ->and(Payment::where('invoice_id', $old->id)->exists())->toBeFalse()
        ->and(Invoice::find($kept->id))->not->toBeNull();
});

it('keeps the audit log 2 years, and 7 years for invoices and payments', function () {
    $invoice = Invoice::factory()->create();
    activity()->log('an old staff change');
    activity()->performedOn($invoice)->log('an old invoice change');
    Activity::query()->update(['created_at' => $this->now->copy()->subYears(3)]);
    activity()->log('a recent change');

    app(RetentionPruner::class)->run(now: $this->now);

    expect(Activity::pluck('description')->all())
        ->toContain('an old invoice change', 'a recent change')
        ->not->toContain('an old staff change');
});
