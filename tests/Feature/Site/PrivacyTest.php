<?php

use App\Enums\DataRequestStatus;
use App\Enums\DataRequestType;
use App\Enums\Role;
use App\Enums\SubscriptionStatus;
use App\Filament\Resources\DataRequests\Pages\ViewDataRequest;
use App\Mail\DataRequestHandled;
use App\Mail\ErasureRequested;
use App\Models\Customer;
use App\Models\DataRequest;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Video;
use App\Models\VideoProgress;
use App\Services\Privacy\Anonymiser;
use Database\Seeders\ProductSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Mail::fake();
    $this->seed([RoleSeeder::class, ProductSeeder::class]);
    $this->user = User::factory()->create(['email' => 'leaving@fixture.test', 'name' => 'Lea Ving', 'password' => 'correct horse battery'])
        ->assignRole(Role::Customer->value);
    $this->customer = Customer::factory()->create([
        'user_id' => $this->user->id, 'email' => 'leaving@fixture.test', 'name' => 'Lea Ving',
        'street' => 'Teststraat 1', 'city' => 'Gent', 'vat_number' => 'BE0123456781', 'po_number' => 'PO-77',
    ]);
    $this->order = Order::factory()->create(['customer_id' => $this->customer->id, 'remark' => 'Called about her VAT number']);
    $this->subscription = Subscription::factory()->create([
        'customer_id' => $this->customer->id, 'product_id' => Product::where('code', 'yearly')->value('id'),
        'status' => SubscriptionStatus::Active, 'starts_on' => today()->subMonth(), 'ends_on' => today()->addYear(),
    ]);
    $this->invoice = Invoice::factory()->create(['customer_id' => $this->customer->id, 'order_id' => $this->order->id, 'billing_name' => 'Lea Ving']);
    $this->payment = Payment::factory()->create(['invoice_id' => $this->invoice->id, 'counterparty_name' => 'L VING']);
    VideoProgress::create(['user_id' => $this->user->id, 'video_id' => Video::factory()->create()->id, 'position_seconds' => 42]);
});

// ---- Export ----

it('exports everything about the customer as a JSON download, without password hashes', function () {
    $response = $this->actingAs($this->user)->get('/account/export')->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private');

    expect($response->headers->get('Content-Disposition'))->toContain('attachment; filename="loopcasts-my-data-');
    $json = $response->json();
    expect($json['login']['email'])->toBe('leaving@fixture.test')
        ->and($json['customer']['street'])->toBe('Teststraat 1')
        ->and($json['orders'][0]['remark'])->toBe('Called about her VAT number')
        ->and($json['invoices'][0]['number'])->toBe($this->invoice->number)
        ->and($json['payments'][0]['counterparty_name'])->toBe('L VING')
        ->and($json['viewing_progress'][0]['position_seconds'])->toBe(42);

    $raw = $response->getContent();
    expect($raw)->not->toContain($this->user->password)->not->toContain('password');

    // The download is on the record (GDPR register), handled straight away.
    expect(DataRequest::where('user_id', $this->user->id)->where('type', DataRequestType::Export)->value('status'))->toBe(DataRequestStatus::Done);
});

it('lets only a logged-in customer download, at most five times a minute', function () {
    $this->get('/account/export')->assertRedirect('/login');

    $this->actingAs($this->user);
    foreach (range(1, 5) as $i) {
        $this->get('/account/export')->assertOk();
    }
    $this->get('/account/export')->assertTooManyRequests();
});

// ---- Erasure request ----

it('records an erasure request after the password check, and tells support without personal data', function () {
    $this->actingAs($this->user);

    $this->post('/account/delete-request', ['password' => 'wrong', 'reason' => 'x'])->assertSessionHasErrors('password');
    expect(DataRequest::count())->toBe(0);

    $this->post('/account/delete-request', ['password' => 'correct horse battery', 'reason' => 'Found another course'])
        ->assertRedirect()->assertSessionHas('status');
    $this->post('/account/delete-request', ['password' => 'correct horse battery']);   // asked twice: one request

    $request = DataRequest::sole();
    expect($request->type)->toBe(DataRequestType::Erasure)->and($request->status)->toBe(DataRequestStatus::Open)
        ->and($request->reason)->toBe('Found another course');

    Mail::assertSent(ErasureRequested::class, function (ErasureRequested $mail) use ($request) {
        $body = $mail->render();

        return $mail->hasTo('support@loopcasts.test')
            && str_contains($body, "/admin/data-requests/{$request->id}")
            && ! str_contains($body, 'leaving@fixture.test') && ! str_contains($body, 'Found another course');
    });
    Mail::assertSentCount(1);

    $this->get('/account')->assertSee('is being handled');
});

// ---- Anonymisation ----

function erasureRequest(User $user): DataRequest
{
    return DataRequest::create(['user_id' => $user->id, 'type' => DataRequestType::Erasure]);
}

it('erases the personal data but keeps invoices and payments for the accountant', function () {
    $this->customer->update(['city' => 'Brugge']);   // leaves "Gent -> Brugge" in the audit log
    DB::table('sessions')->insert(['id' => 'sess-1', 'user_id' => $this->user->id, 'payload' => '', 'last_activity' => time()]);
    $admin = User::factory()->withTwoFactor()->create()->assignRole(Role::Admin->value);
    $request = erasureRequest($this->user);

    app(Anonymiser::class)->erase($request, $admin, 'Asked by mail too');

    $this->user->refresh();
    expect($this->user->email)->toBe("erased-user-{$this->user->id}@erased.invalid")
        ->and($this->user->name)->toBeNull()->and($this->user->password)->toBeNull()
        ->and($this->user->disabled_at)->not->toBeNull()
        ->and($this->user->getRoleNames())->toBeEmpty();

    $this->customer->refresh();
    expect($this->customer->email)->toEndWith('@erased.invalid')
        ->and([$this->customer->name, $this->customer->street, $this->customer->city, $this->customer->vat_number, $this->customer->po_number])->each->toBeNull();

    expect($this->order->fresh()->remark)->toBeNull()
        ->and($this->subscription->fresh()->status)->toBe(SubscriptionStatus::Cancelled)
        ->and(VideoProgress::where('user_id', $this->user->id)->count())->toBe(0)
        ->and(DB::table('sessions')->where('user_id', $this->user->id)->count())->toBe(0);

    // Kept: the invoice with its billing snapshot, and the bank line (7-year retention).
    expect($this->invoice->fresh()->billing_name)->toBe('Lea Ving')
        ->and($this->payment->fresh()->invoice_id)->toBe($this->invoice->id);

    // The audit log no longer holds the old values, but does show who erased what.
    $log = Activity::where('subject_type', Customer::class)->where('subject_id', $this->customer->id)->pluck('properties')->toJson();
    expect($log)->not->toContain('Gent')->not->toContain('leaving@fixture.test');
    $entry = Activity::where('description', 'personal data erased')->sole();
    expect($entry->causer_id)->toBe($admin->id)->and($entry->properties->toJson())->not->toContain('leaving');

    expect($request->fresh()->status)->toBe(DataRequestStatus::Done)->and($request->fresh()->outcome)->toContain('Asked by mail too');
    Mail::assertSent(DataRequestHandled::class, fn ($mail) => $mail->hasTo('leaving@fixture.test'));
});

it('refuses to erase a staff login or a request that is already handled', function () {
    $admin = User::factory()->withTwoFactor()->create()->assignRole(Role::Admin->value);
    $staffRequest = erasureRequest(User::factory()->create()->assignRole(Role::Support->value));
    $done = DataRequest::create(['user_id' => $this->user->id, 'type' => DataRequestType::Erasure, 'status' => DataRequestStatus::Rejected]);

    expect(fn () => app(Anonymiser::class)->erase($staffRequest, $admin))->toThrow(DomainException::class, 'staff login');
    expect(fn () => app(Anonymiser::class)->erase($done, $admin))->toThrow(DomainException::class);
    expect($this->user->fresh()->email)->toBe('leaving@fixture.test');
});

// ---- Panel ----

it('lets only admin erase; support can reject with a reason the customer receives', function () {
    $request = erasureRequest($this->user);
    $support = User::factory()->create()->assignRole(Role::Support->value);
    $admin = User::factory()->withTwoFactor()->create()->assignRole(Role::Admin->value);

    $this->actingAs($support);
    Livewire::test(ViewDataRequest::class, ['record' => $request->getRouteKey()])
        ->assertActionHidden('erase')
        ->callAction('reject', ['outcome' => 'You still have an open refund; we erase after it is paid.'])
        ->assertNotified();
    expect($request->fresh()->status)->toBe(DataRequestStatus::Rejected)->and($request->fresh()->handled_by)->toBe($support->id);
    Mail::assertSent(DataRequestHandled::class, fn ($mail) => $mail->hasTo('leaving@fixture.test') && str_contains($mail->render(), 'open refund'));

    $again = erasureRequest($this->user);
    $this->actingAs($admin);
    Livewire::test(ViewDataRequest::class, ['record' => $again->getRouteKey()])->callAction('erase')->assertNotified();
    expect($this->user->fresh()->email)->toEndWith('@erased.invalid');

    // Content staff do not see GDPR requests at all.
    $this->actingAs(User::factory()->create()->assignRole(Role::Content->value))
        ->get("/admin/data-requests/{$request->id}")->assertForbidden();
});
