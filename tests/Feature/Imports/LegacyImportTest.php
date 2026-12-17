<?php

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMatchStatus;
use App\Enums\Role;
use App\Enums\SubscriptionStatus;
use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Models\Course;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceSequence;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionSeat;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Video;
use App\Services\Payments\PaymentMatcher;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\LegacyFixture;

beforeEach(function () {
    Storage::fake('local');   // the report CSVs must not land in the real storage folder
    $this->legacy = LegacyFixture::create();
});

afterEach(function () {
    File::deleteDirectory($this->legacy);
});

function importAll(string $dir, array $options = [])
{
    return test()->artisan('import:all', ['--path' => $dir, ...$options]);
}

it('imports the catalogue and cleans level, dates and prices', function () {
    importAll($this->legacy)->assertSuccessful();

    $basics = Course::where('slug', 'n8n-basics')->firstOrFail();
    $webhooks = Course::where('slug', 'webhooks-from-zero')->firstOrFail();

    expect($basics->level->value)->toBe('beginner')                         // "easy"
        ->and($webhooks->level)->toBeNull()                                   // empty: staff decide, no guess
        ->and($webhooks->published_on->toDateString())->toBe('2023-10-13')   // "10/13/2023" read as month/day
        ->and($webhooks->single_price_cents)->toBe(3900)                     // missing: handbook price
        ->and(Video::count())->toBe(4)
        ->and($basics->videos()->orderBy('position')->pluck('position')->all())->toBe([1, 2]);
});

it('imports orders, customers and logins from the messy sheets', function () {
    importAll($this->legacy)
        ->expectsOutputToContain('duplicate order')
        ->expectsOutputToContain("order only in Lotte's conflicted copy")
        ->assertSuccessful();

    expect(Order::count())->toBe(5)                                            // 6 rows, 1 duplicate dropped
        ->and(Customer::where('email', 'dana@teamfix.test')->value('vat_number'))->toBe('BE0999888777')
        ->and(Customer::where('email', 'dana@teamfix.test')->value('country_code'))->toBe('BE')
        ->and(Customer::where('email', 'carl@example.test')->value('country_code'))->toBe('US')   // "carl@example,test" repaired
        ->and(Customer::where('email', 'extra@example.test')->exists())->toBeFalse();            // only in the conflicted copy

    $alice = Order::where('legacy_ref', 'orders-2026:row-2')->firstOrFail();
    expect($alice->status)->toBe(OrderStatus::Paid)                             // red row = account created
        ->and($alice->ordered_at->toDateString())->toBe('2026-01-05')
        ->and($alice->price_excl_cents)->toBe(14900);

    expect(Order::where('legacy_ref', 'orders-2026:row-5')->value('status'))->toBe(OrderStatus::Pending);

    $bram = Customer::where('email', 'bram@fixture-data.test')->firstOrFail();
    expect($bram->coursePurchases()->first()->course->slug)->toBe('webhooks-from-zero');   // "course: webhooks"

    expect(User::count())->toBe(6)                                             // ALICE@ and alice@ merged
        ->and(User::whereNull('legacy_password_md5')->count())->toBe(0)
        ->and(User::role(Role::Customer->value)->count())->toBe(6)
        ->and(User::whereNotNull('password')->count())->toBe(0);
});

it('imports logins that outlived their end date as expired', function () {
    importAll($this->legacy)->expectsOutputToContain('login was still active after its end date')->assertSuccessful();

    $old = Customer::where('email', 'old@example.test')->firstOrFail();

    expect($old->subscriptions()->first()->status)->toBe(SubscriptionStatus::Expired)
        ->and(Customer::where('email', 'alice@example.test')->first()->subscriptions()->where('status', SubscriptionStatus::Active)->count())->toBe(1);
});

it('links team seats to the licence of their company by e-mail domain', function () {
    importAll($this->legacy)->expectsOutputToContain('seat names only in an Excel comment')->assertSuccessful();

    $licences = Customer::where('email', 'dana@teamfix.test')->firstOrFail()->subscriptions()->orderBy('starts_on')->get();

    expect($licences)->toHaveCount(2)
        ->and($licences[0]->status)->toBe(SubscriptionStatus::Expired)
        ->and($licences[1]->status)->toBe(SubscriptionStatus::Active);

    $a = SubscriptionSeat::where('email', 'a@teamfix.test')->firstOrFail();
    $b = SubscriptionSeat::where('email', 'b@teamfix.test')->firstOrFail();

    expect($a->subscription_id)->toBe($licences[1]->id)->and($a->removed_on)->toBeNull()
        ->and($b->subscription_id)->toBe($licences[0]->id)->and($b->removed_on->toDateString())->toBe('2026-01-03')
        ->and($a->user_id)->not->toBeNull();
});

it('imports the invoice register, keeps legacy numbers and continues after them', function () {
    importAll($this->legacy)
        ->expectsOutputToContain('invoice number missing (gap in the numbering)')
        ->expectsOutputToContain('2026-0004')
        ->expectsOutputToContain('total does not add up')
        ->assertSuccessful();

    $first = Invoice::where('number', '2026-0001')->firstOrFail();
    $credit = Invoice::where('number', '2026-0005')->firstOrFail();

    expect($first->total_cents)->toBe(18029)                                   // sheet said 180,92
        ->and($first->status)->toBe(InvoiceStatus::Credited)
        ->and($first->is_legacy)->toBeTrue()
        ->and($credit->type)->toBe(InvoiceType::CreditNote)
        ->and($credit->credits_invoice_id)->toBe($first->id)
        ->and(Invoice::where('number', '2026-0003')->firstOrFail()->issued_on->toDateString())->toBe('2026-05-08')   // "05/08/2026" in a June export
        ->and(InvoiceSequence::find('2026')->last_number)->toBe(5)
        ->and(InvoiceSequence::find('M26-02')->last_number)->toBe(1);
});

it('derives paid-until for monthly subscribers and expires those who stopped paying', function () {
    importAll($this->legacy)->expectsOutputToContain('monthly subscriber stopped paying')->assertSuccessful();

    $monthly = Customer::where('email', 'carl@example.test')->firstOrFail()->subscriptions()->firstOrFail();

    expect($monthly->ends_on->toDateString())->toBe('2026-02-09')            // January paid, February overdue
        ->and($monthly->status)->toBe(SubscriptionStatus::Expired);
});

it('imports bank lines, skips costs and matches payments to invoices', function () {
    importAll($this->legacy)
        ->expectsOutputToContain('paid according to the bank, but not green in the register')
        ->assertSuccessful();

    expect(Payment::count())->toBe(3);                                         // the -10,89 cost is not a payment

    $byNumber = Payment::where('message', 'factuur 2026-0002')->firstOrFail();
    $byName = Payment::where('counterparty_name', 'CARL FIXTURE')->firstOrFail();

    expect($byNumber->match_status)->toBe(PaymentMatchStatus::Matched)
        ->and($byNumber->invoice->number)->toBe('2026-0002')
        ->and($byNumber->invoice->status)->toBe(InvoiceStatus::Paid)
        ->and($byName->match_status)->toBe(PaymentMatchStatus::Matched)       // the register already says paid, the bank agrees
        ->and($byName->match_method)->toBe(PaymentMatcher::METHOD_REGISTER_PAID)
        ->and($byName->invoice->number)->toBe('M26-01-001')
        ->and(Payment::where('counterparty_name', 'Nobody')->value('match_status'))->toBe(PaymentMatchStatus::Unmatched);
});

it('is idempotent: a second run changes nothing', function () {
    importAll($this->legacy)->assertSuccessful();

    $counts = fn () => [Course::count(), Video::count(), Customer::count(), Order::count(), User::count(), Subscription::count(), SubscriptionSeat::count(), Invoice::count(), Payment::count()];
    $statuses = fn () => [Invoice::orderBy('id')->pluck('status')->all(), Subscription::orderBy('id')->get()->map(fn ($s) => $s->ends_on?->toDateString())->all(), Payment::orderBy('id')->pluck('match_status')->all()];
    $before = [$counts(), $statuses()];

    importAll($this->legacy)
        ->doesntExpectOutputToContain(' created ')
        ->doesntExpectOutputToContain(' updated ')
        ->assertSuccessful();

    expect([$counts(), $statuses()])->toBe($before);
});

it('changes nothing on a dry run', function () {
    importAll($this->legacy, ['--dry-run' => true])->expectsOutputToContain('Dry run: nothing was saved.')->assertSuccessful();

    expect(Order::count())->toBe(0)->and(Invoice::count())->toBe(0)->and(Payment::count())->toBe(0);
});

it('writes one audit-log entry per import instead of one per row', function () {
    importAll($this->legacy)->assertSuccessful();

    expect(Activity::count())->toBe(6)
        ->and(Activity::where('log_name', 'import')->pluck('description')->all())
        ->toBe(['import catalogue', 'import customers', 'import invoices', 'import bank', 'import support-mails', 'import subscribers']);
});

it('imports the old support mailbox as closed tickets, with the old answer times and the attacks flagged', function () {
    Mail::fake();
    importAll($this->legacy)->assertSuccessful()->expectsOutputToContain('old mailbox: answered twice or more');

    $bram = Ticket::where('legacy_ref', 'support-inbox:1')->sole();
    expect(Ticket::count())->toBe(3)
        ->and(Ticket::where('status', '!=', TicketStatus::Closed)->exists())->toBeFalse()
        ->and($bram->customer?->email)->toBe('bram@fixture-data.test')
        ->and($bram->category)->toBe(TicketCategory::Password)
        ->and($bram->legacy_answered_by)->toBe(['lotte', 'pieter'])
        ->and($bram->first_responded_at->diffInHours($bram->received_at, true))->toEqual(30)
        ->and(Ticket::where('legacy_ref', 'support-inbox:3')->value('risk_flags'))->toContain('impersonation');
    Mail::assertNothingSent();   // no receipts for old mail

    importAll($this->legacy)->assertSuccessful();
    expect(Ticket::count())->toBe(3);
});

it('stops with a clear message when the legacy folder is missing', function () {
    $this->artisan('import:catalogue', ['--path' => '/nope'])
        ->expectsOutputToContain('Legacy data folder not found')
        ->assertFailed();
});
