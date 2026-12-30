<?php

use App\Enums\AssistantActionStatus;
use App\Enums\AssistantActionType;
use App\Enums\Role;
use App\Enums\SubscriptionStatus;
use App\Filament\Resources\AssistantActions\AssistantActionResource;
use App\Filament\Resources\AssistantActions\Pages\ListAssistantActions;
use App\Filament\Resources\AssistantActions\Pages\ViewAssistantAction;
use App\Mail\InvoiceCopy;
use App\Mcp\Servers\StaffAssistant;
use App\Mcp\Tools\ExtendAccess;
use App\Mcp\Tools\ResendInvoice;
use App\Mcp\Tools\SendPasswordLink;
use App\Models\AssistantAction;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Assistant\AssistantActions;
use App\Services\Privacy\Anonymiser;
use App\Services\Privacy\RetentionPruner;
use Database\Seeders\ProductSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed([RoleSeeder::class, ProductSeeder::class]);
    Storage::fake('local');
    Mail::fake();
});

function staffMember(Role $role): User
{
    return User::factory()->withTwoFactor()->create()->assignRole($role->value);
}

function customerWithLogin(string $email = 'jos.peeters@example.org'): Customer
{
    $user = User::factory()->create(['email' => $email])->assignRole(Role::Customer->value);

    return Customer::factory()->create(['name' => 'Jos Peeters', 'email' => $email, 'user_id' => $user->id]);
}

it('lists the action tools only for the roles that could do the action by hand', function () {
    StaffAssistant::actingAs(staffMember(Role::Support))->tools()
        ->assertRegistered([ResendInvoice::class, SendPasswordLink::class, ExtendAccess::class]);

    StaffAssistant::actingAs(staffMember(Role::Finance))->tools()
        ->assertRegistered([ResendInvoice::class, SendPasswordLink::class])
        ->assertNotRegistered([ExtendAccess::class]);

    StaffAssistant::actingAs(staffMember(Role::Marketing))->tools()
        ->assertNotRegistered([ResendInvoice::class, SendPasswordLink::class, ExtendAccess::class]);
});

it('only creates a request: nothing is sent until a person approves it in the panel', function () {
    $jos = customerWithLogin();
    $invoice = Invoice::factory()->for($jos)->create(['number' => '2026-0412']);
    $support = staffMember(Role::Support);

    StaffAssistant::actingAs($support)->tool(ResendInvoice::class, ['invoice_number' => '2026-0412', 'reason' => 'Customer asked for a copy for the accountant.'])
        ->assertOk()
        ->assertSee(['waiting for approval', 'Mail a copy of invoice 2026-0412 to Jos Peeters', '/admin/assistant-actions/'])
        ->assertDontSee('jos.peeters@example.org');

    Mail::assertNothingSent();
    $action = AssistantAction::sole();
    expect($action->status)->toBe(AssistantActionStatus::Pending)
        ->and($action->customer_id)->toBe($jos->id)
        ->and($action->requested_by)->toBe($support->id);

    // Asking again gives the same request, not a second one.
    StaffAssistant::actingAs($support)->tool(ResendInvoice::class, ['invoice_number' => '2026-0412', 'reason' => 'Asked again.'])->assertOk();
    expect(AssistantAction::count())->toBe(1);

    $done = app(AssistantActions::class)->approve($action, $support);

    expect($done->status)->toBe(AssistantActionStatus::Done)
        ->and($done->decided_by)->toBe($support->id)
        ->and($invoice->fresh()->pdf_path)->not->toBeNull();
    Mail::assertSent(InvoiceCopy::class, fn (InvoiceCopy $mail) => $mail->hasTo('jos.peeters@example.org') && $mail->invoice->is($invoice));

    // A second click does nothing.
    expect(fn () => app(AssistantActions::class)->approve($action->fresh(), $support))->toThrow(DomainException::class, 'Done');
    Mail::assertSentCount(1);
});

it('refuses old Word invoices and erased customers', function () {
    $legacy = Invoice::factory()->for(customerWithLogin())->create(['number' => '2026-0007', 'is_legacy' => true]);
    $erased = Invoice::factory()->for(Customer::factory()->create(['email' => 'erased-customer-9'.Anonymiser::ERASED_DOMAIN]))->create(['number' => '2026-0008']);
    $support = staffMember(Role::Support);

    StaffAssistant::actingAs($support)->tool(ResendInvoice::class, ['invoice_number' => $legacy->number, 'reason' => 'Customer asked for it.'])
        ->assertHasErrors(['old Word invoice']);
    StaffAssistant::actingAs($support)->tool(ResendInvoice::class, ['invoice_number' => $erased->number, 'reason' => 'Customer asked for it.'])
        ->assertHasErrors(['erased']);
    StaffAssistant::actingAs($support)->tool(ResendInvoice::class, ['invoice_number' => '2099-0001', 'reason' => 'Customer asked for it.'])
        ->assertHasErrors(['No invoice']);

    expect(AssistantAction::count())->toBe(0);
});

it('sends the normal password link to the login address, never to staff', function () {
    Notification::fake();
    $jos = customerWithLogin();
    $support = staffMember(Role::Support);

    StaffAssistant::actingAs($support)->tool(SendPasswordLink::class, ['customer_id' => $jos->id, 'reason' => 'Customer cannot log in.'])
        ->assertOk()->assertSee('choose a new password');
    app(AssistantActions::class)->approve(AssistantAction::sole(), $support);

    Notification::assertSentTo($jos->user, ResetPassword::class);

    $staffLogin = staffMember(Role::Admin);
    $sneaky = Customer::factory()->create(['user_id' => $staffLogin->id]);
    StaffAssistant::actingAs($support)->tool(SendPasswordLink::class, ['customer_id' => $sneaky->id, 'reason' => 'Customer cannot log in.'])
        ->assertHasErrors(['belongs to staff']);

    $noLogin = Customer::factory()->create();
    StaffAssistant::actingAs($support)->tool(SendPasswordLink::class, ['customer_id' => $noLogin->id, 'reason' => 'Customer cannot log in.'])
        ->assertHasErrors(['no login']);
});

it('gives a few extra days, once a month per plan, within the limits', function () {
    $jos = customerWithLogin();
    $plan = Subscription::factory()->for($jos)->create(['ends_on' => today()->addDays(3)]);
    $support = staffMember(Role::Support);

    StaffAssistant::actingAs($support)->tool(ExtendAccess::class, ['plan_id' => $plan->id, 'days' => 15, 'reason' => 'Videos did not play for two weeks.'])
        ->assertHasErrors();
    StaffAssistant::actingAs($support)->tool(ExtendAccess::class, ['plan_id' => $plan->id, 'days' => 7, 'reason' => 'Videos did not play for a week.'])
        ->assertOk()->assertSee('7 extra days');

    $done = app(AssistantActions::class)->approve(AssistantAction::sole(), $support);

    expect($plan->fresh()->ends_on->toDateString())->toBe(today()->addDays(10)->toDateString())
        ->and($done->result)->toContain('Access extended');
    expect(Activity::where('subject_type', Subscription::class)->where('subject_id', $plan->id)->where('event', 'updated')->exists())->toBeTrue();

    StaffAssistant::actingAs($support)->tool(ExtendAccess::class, ['plan_id' => $plan->id, 'days' => 3, 'reason' => 'Asked once more.'])
        ->assertHasErrors(['already got extra days']);
});

it('counts extra days from today for a plan that just ended, and refuses cancelled plans', function () {
    $support = staffMember(Role::Support);
    $ended = Subscription::factory()->for(customerWithLogin())->create(['ends_on' => today()->subDays(5), 'status' => SubscriptionStatus::Expired]);
    $cancelled = Subscription::factory()->for(customerWithLogin('other@example.org'))->create(['status' => SubscriptionStatus::Cancelled]);

    $action = app(AssistantActions::class)->propose($support, AssistantActionType::ExtendAccess, $ended, ['days' => 5], 'Renewal mail went to spam.');
    app(AssistantActions::class)->approve($action, $support);

    expect($ended->fresh()->ends_on->toDateString())->toBe(today()->addDays(5)->toDateString())
        ->and($ended->fresh()->status)->toBe(SubscriptionStatus::Active);

    expect(fn () => app(AssistantActions::class)->propose($support, AssistantActionType::ExtendAccess, $cancelled, ['days' => 5], 'Please.'))
        ->toThrow(DomainException::class, 'active or recently expired');
});

it('checks the approver too: role, expiry and changes since the request', function () {
    $jos = customerWithLogin();
    $plan = Subscription::factory()->for($jos)->create();
    $support = staffMember(Role::Support);
    $actions = app(AssistantActions::class);

    $action = $actions->propose($support, AssistantActionType::ExtendAccess, $plan, ['days' => 7], 'Goodwill.');
    expect(fn () => $actions->approve($action, staffMember(Role::Finance)))->toThrow(DomainException::class, 'may not approve');

    $plan->update(['status' => SubscriptionStatus::Cancelled]);
    expect(fn () => $actions->approve($action, $support))->toThrow(DomainException::class, 'active or recently expired');
    expect($action->fresh()->status)->toBe(AssistantActionStatus::Pending);

    $this->travel(AssistantActions::VALID_HOURS + 1)->hours();
    expect(fn () => $actions->approve($action->fresh(), $support))->toThrow(DomainException::class, 'Expired');
    expect($action->fresh()->status)->toBe(AssistantActionStatus::Expired);
});

it('stops after the daily limit per person', function () {
    $support = staffMember(Role::Support);
    $jos = customerWithLogin();
    $invoices = Invoice::factory()->count(AssistantActions::DAILY_LIMIT + 1)->for($jos)->create();
    $actions = app(AssistantActions::class);

    foreach ($invoices->take(AssistantActions::DAILY_LIMIT) as $invoice) {
        $actions->propose($support, AssistantActionType::ResendInvoice, $invoice, [], 'Customer asked.');
    }

    expect(fn () => $actions->propose($support, AssistantActionType::ResendInvoice, $invoices->last(), [], 'Customer asked.'))
        ->toThrow(DomainException::class, 'limit');
});

it('lets staff approve or reject in the panel, and shows each role only its own kind of request', function () {
    $jos = customerWithLogin();
    $support = staffMember(Role::Support);
    $actions = app(AssistantActions::class);
    $resend = $actions->propose($support, AssistantActionType::ResendInvoice, Invoice::factory()->for($jos)->create(), [], 'Customer asked.');
    $extend = $actions->propose($support, AssistantActionType::ExtendAccess, Subscription::factory()->for($jos)->create(), ['days' => 2], 'Goodwill.');

    Livewire::actingAs($support)->test(ListAssistantActions::class)
        ->assertCanSeeTableRecords([$resend, $extend])
        ->callTableAction('approve', $resend)
        ->callTableAction('reject', $extend)
        ->assertNotified();

    expect($resend->fresh()->status)->toBe(AssistantActionStatus::Done)
        ->and($extend->fresh()->status)->toBe(AssistantActionStatus::Rejected)
        ->and($extend->fresh()->decided_by)->toBe($support->id);

    $finance = staffMember(Role::Finance);
    $this->actingAs($finance)->get(AssistantActionResource::getUrl('view', ['record' => $extend]))->assertNotFound();   // not even shown to exist
    $this->actingAs($finance)->get(AssistantActionResource::getUrl('view', ['record' => $resend]))->assertOk()->assertSee('Mail a copy of invoice');
    $this->actingAs(staffMember(Role::Content))->get(AssistantActionResource::getUrl())->assertForbidden();

    Livewire::actingAs($finance)->test(ViewAssistantAction::class, ['record' => $resend->getRouteKey()])
        ->assertActionHidden('approve');
});

it('erases requests with the customer and deletes them after a year', function () {
    $jos = customerWithLogin();
    $support = staffMember(Role::Support);
    $actions = app(AssistantActions::class);
    $actions->propose($support, AssistantActionType::ResendInvoice, Invoice::factory()->for($jos)->create(), [], 'Jos Peeters asked for a copy.');

    $this->travel(13)->months();
    expect(app(RetentionPruner::class)->run()['assistant_requests_deleted'])->toBe(1);

    $this->travelBack();
    $actions->propose($support, AssistantActionType::ResendInvoice, Invoice::factory()->for($jos)->create(), [], 'Jos Peeters asked again.');
    app(Anonymiser::class)->eraseInactive($jos);

    expect(AssistantAction::count())->toBe(0)
        ->and(Activity::where('subject_type', AssistantAction::class)->pluck('properties')->implode(fn ($p) => json_encode($p)))->not->toContain('Jos Peeters');
});
