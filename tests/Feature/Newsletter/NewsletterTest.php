<?php

use App\Enums\Role;
use App\Filament\Resources\Newsletters\NewsletterResource;
use App\Filament\Resources\Subscribers\SubscriberResource;
use App\Mail\NewsletterConfirm;
use App\Mail\NewsletterMail;
use App\Models\Customer;
use App\Models\Newsletter;
use App\Models\NewsletterDelivery;
use App\Models\Subscriber;
use App\Models\User;
use App\Services\Automation\AutomationTokens;
use App\Services\Newsletter\NewsletterFlow;
use App\Services\Newsletter\NewsletterSender;
use App\Services\Newsletter\SubscriberList;
use App\Services\Privacy\DataExport;
use App\Services\Privacy\RetentionPruner;
use Database\Seeders\ProductSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\LegacyFixture;

beforeEach(function () {
    $this->seed([RoleSeeder::class, ProductSeeder::class]);
});

function newsletterStaff(Role $role): User
{
    return User::factory()->withTwoFactor()->create()->assignRole($role->value);
}

it('imports the old list: customers stay, others must confirm, "unsubscribe" replies are off', function () {
    Storage::fake('local');
    $dir = LegacyFixture::create();

    try {
        $this->artisan('import:all', ['--path' => $dir])->assertSuccessful();
        $this->artisan('import:subscribers', ['--path' => $dir])->assertSuccessful();   // a second run changes nothing
    } finally {
        File::deleteDirectory($dir);
    }

    $alice = Subscriber::findByEmail('alice@example.test');
    expect($alice->status)->toBe(Subscriber::SUBSCRIBED)
        ->and($alice->source)->toBe(Subscriber::FROM_IMPORT_CUSTOMER)
        ->and($alice->customer_id)->toBe(Customer::where('email', 'alice@example.test')->value('id'))
        ->and($alice->legacy_added_on?->toDateString())->toBe('2024-04-25');   // Excel serial 45407

    // Nina is not a customer: she gets the confirm mail. Olaf's reply names her, but only Olaf is taken off.
    expect(Subscriber::findByEmail('nina@reader.test')->status)->toBe(Subscriber::PENDING);

    $olaf = Subscriber::where('email_hash', Subscriber::hash('olaf@reader.test'))->sole();
    expect($olaf->status)->toBe(Subscriber::UNSUBSCRIBED)
        ->and($olaf->email)->toBeNull()
        ->and($olaf->first_name)->toBeNull()
        ->and($olaf->unsubscribe_reason)->toBe('reply (old inbox)');

    // The bad row and the duplicate are skipped; Pia's unclear reply changes nothing (a person reads it).
    expect(Subscriber::count())->toBe(3)
        ->and(Subscriber::where('email_hash', Subscriber::hash('pia@reader.test'))->exists())->toBeFalse();
});

it('signs up with double opt-in: nothing happens until the owner clicks', function () {
    Mail::fake();

    $this->post('/newsletter', ['email' => ' Nina@Reader.test', 'first_name' => 'Nina'])->assertRedirect();

    $nina = Subscriber::findByEmail('nina@reader.test');
    expect($nina->status)->toBe(Subscriber::PENDING);
    Mail::assertSent(NewsletterConfirm::class, fn (NewsletterConfirm $mail) => $mail->hasTo('nina@reader.test'));

    // Opening the link (a mail scanner does that) does not confirm: the button on the page does.
    $this->get(route('newsletter.confirm', $nina->token))->assertOk()->assertSee('Yes, send me the newsletter');
    expect($nina->fresh()->status)->toBe(Subscriber::PENDING);

    $this->post(route('newsletter.confirm.store', $nina->token))->assertOk()->assertSee('you are on the list');
    expect($nina->fresh())->status->toBe(Subscriber::SUBSCRIBED)->consent_at->not->toBeNull();

    // Signing up again: same answer, no mail. The form does not tell who is on the list.
    Mail::fake();
    $this->post('/newsletter', ['email' => 'nina@reader.test'])->assertRedirect()->assertSessionHas('status');
    Mail::assertNothingSent();
});

it('unsubscribes in one click from the mail client, and keeps only the hash', function () {
    $subscriber = Subscriber::factory()->create(['email' => 'jos@reader.test', 'email_hash' => Subscriber::hash('jos@reader.test')]);
    $newsletter = Newsletter::factory()->create(['status' => Newsletter::SENT]);

    $mail = new NewsletterMail($newsletter, $subscriber);
    expect($mail->headers()->text)->toMatchArray([
        'List-Unsubscribe' => '<'.$mail->unsubscribeUrl().'>',
        'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
    ]);

    // Opening the link does nothing yet.
    $this->get($mail->unsubscribeUrl())->assertOk()->assertSee('Unsubscribe');
    expect($subscriber->fresh()->status)->toBe(Subscriber::SUBSCRIBED);

    // RFC 8058: the mail client posts without a CSRF token.
    $this->post($mail->unsubscribeUrl(), ['List-Unsubscribe' => 'One-Click'])->assertOk();

    expect($subscriber->fresh())
        ->status->toBe(Subscriber::UNSUBSCRIBED)
        ->email->toBeNull()
        ->first_name->toBeNull()
        ->email_hash->toBe(Subscriber::hash('jos@reader.test'))
        ->unsubscribe_reason->toBe('one-click')
        ->unsubscribed_after_id->toBe($newsletter->id);

    $this->get(route('newsletter.unsubscribe', str_repeat('x', 40)))->assertNotFound();
});

it('sends in batches, skips who unsubscribed during the send, and reports when done', function () {
    Mail::fake();
    config(['loopcast.newsletter.batch_size' => 2]);
    $subscribers = Subscriber::factory()->count(3)->create();
    Subscriber::factory()->pending()->create();
    Subscriber::factory()->create(['status' => Subscriber::UNSUBSCRIBED, 'email' => null]);
    $newsletter = Newsletter::factory()->scheduled()->create(['body' => 'Hi [FIRST_NAME], new videos!']);
    $sender = app(NewsletterSender::class);

    $first = $sender->sendBatch();
    expect($first['status'])->toBe('sending')
        ->and($first['batch']['sent'])->toBe(2)
        ->and($first['totals'])->toMatchArray(['recipients' => 3, 'remaining' => 1])
        ->and($newsletter->fresh()->status)->toBe(Newsletter::SENDING);

    app(SubscriberList::class)->unsubscribe($subscribers[2], 'link');

    $last = $sender->sendBatch();
    expect($last['status'])->toBe('finished')
        ->and($last['totals'])->toMatchArray(['sent' => 2, 'skipped' => 1, 'failed' => 0, 'remaining' => 0])
        ->and($last['mail']['subject'])->toBe('Newsletter sent: 2 mails')
        ->and($last['mail']['text'])->not->toContain('@')
        ->and($newsletter->fresh()->status)->toBe(Newsletter::SENT)
        ->and($sender->sendBatch())->toBe(['status' => 'idle']);

    Mail::assertSent(NewsletterMail::class, 2);
    Mail::assertSent(NewsletterMail::class, fn (NewsletterMail $mail) => $mail->hasTo($subscribers[0]->email)
        && str_contains($mail->render(), "Hi {$subscribers[0]->first_name}, new videos!")
        && str_contains($mail->render(), $mail->unsubscribeUrl()));
});

it('pauses when the mail server refuses, without the address in the error, and tries again later', function () {
    Subscriber::factory()->count(5)->create();
    $newsletter = Newsletter::factory()->scheduled()->create();
    Mail::shouldReceive('to')->andThrow(new RuntimeException('550 5.1.1 <bob@reader.test>: mailbox unavailable'));

    $result = app(NewsletterSender::class)->sendBatch();

    expect($result['status'])->toBe('error')
        ->and($result['batch']['failed'])->toBe(3)
        ->and($result['totals']['remaining'])->toBe(5);
    $failed = NewsletterDelivery::where('status', NewsletterDelivery::FAILED)->get();
    expect($failed)->toHaveCount(3)
        ->and($failed->first()->attempts)->toBe(1)
        ->and($failed->first()->last_error)->toContain('[address]')->not->toContain('bob@')
        ->and($newsletter->fresh()->status)->toBe(Newsletter::SENDING);
});

it('needs a test mail before approval, and a changed text needs a new test', function () {
    Mail::fake();
    Subscriber::factory()->create();
    $staff = newsletterStaff(Role::Marketing);
    $newsletter = Newsletter::factory()->create();
    $flow = app(NewsletterFlow::class);

    expect(fn () => $flow->approve($newsletter, $staff, now()->addDay()))->toThrow(DomainException::class, 'test');

    $flow->sendTest($newsletter, $staff);
    Mail::assertSent(NewsletterMail::class, fn (NewsletterMail $mail) => $mail->hasTo($staff->email) && $mail->test);

    $newsletter->update(['body' => 'Changed after the test']);
    expect($newsletter->fresh()->test_sent_at)->toBeNull();

    $flow->sendTest($newsletter, $staff);
    $flow->approve($newsletter->fresh(), $staff, now()->addDay());
    expect($newsletter->fresh())->status->toBe(Newsletter::SCHEDULED)->approved_by->toBe($staff->id);

    $flow->cancel($newsletter->fresh());
    expect($newsletter->fresh()->status)->toBe(Newsletter::DRAFT);
});

it('asks the old list to confirm once, and deletes who does not click within 30 days', function () {
    Mail::fake();
    $customer = Subscriber::factory()->create(['source' => Subscriber::FROM_IMPORT_CUSTOMER]);
    $old = Subscriber::factory()->pending(Subscriber::FROM_IMPORT_RECONFIRM)->count(2)->create();
    $staff = newsletterStaff(Role::Marketing);
    $flow = app(NewsletterFlow::class);

    $reconfirm = $flow->prepareReconfirm($staff);
    expect($flow->audience($reconfirm))->toBe(2);
    $flow->sendTest($reconfirm, $staff);
    $flow->approve($reconfirm->fresh(), $staff, now());
    app(NewsletterSender::class)->sendBatch();

    expect(Mail::sent(NewsletterMail::class, fn (NewsletterMail $mail) => ! $mail->test))->toHaveCount(2);
    Mail::assertNotSent(NewsletterMail::class, fn (NewsletterMail $mail) => $mail->hasTo($customer->email));
    Mail::assertSent(NewsletterMail::class, fn (NewsletterMail $mail) => str_contains($mail->render(), route('newsletter.confirm', $old[0]->token)));

    // One clicks, the other does not.
    $this->post(route('newsletter.confirm.store', $old[0]->token))->assertOk();

    $done = app(RetentionPruner::class)->run(now: now()->addDays(31));

    expect($done['newsletter_addresses_expired'])->toBe(1)
        ->and($old[0]->fresh()->status)->toBe(Subscriber::SUBSCRIBED)
        ->and($old[1]->fresh())->status->toBe(Subscriber::UNSUBSCRIBED)->email->toBeNull()->unsubscribe_reason->toBe('not confirmed');
});

it('lets n8n send batches with its own token only', function () {
    $token = app(AutomationTokens::class)->issue('newsletter')->plainTextToken;
    $this->withToken($token)->postJson('/api/newsletters/send-batch')->assertOk()->assertJson(['status' => 'idle']);
    $this->app['auth']->forgetGuards();

    $other = app(AutomationTokens::class)->issue('monitoring')->plainTextToken;
    $this->withToken($other)->postJson('/api/newsletters/send-batch')->assertForbidden();
});

it('lets a customer switch the newsletter on and off, and takes them off the list on erasure', function () {
    $user = User::factory()->create(['email' => 'kim@reader.test'])->assignRole(Role::Customer->value);
    Customer::factory()->create(['user_id' => $user->id, 'email' => 'kim@reader.test', 'name' => 'Kim Peeters']);

    $this->actingAs($user)->post(route('account.newsletter'), ['wanted' => '1'])->assertRedirect(route('account'));
    expect(Subscriber::findByEmail('kim@reader.test'))
        ->status->toBe(Subscriber::SUBSCRIBED)->first_name->toBe('Kim')->consent_note->toContain('account page');
    $this->actingAs($user)->get(route('account'))->assertSee('Stop the newsletter');
    expect(app(DataExport::class)->for($user)['newsletter']['status'])->toBe(Subscriber::SUBSCRIBED);

    $this->actingAs($user)->post(route('account.newsletter'), ['wanted' => '0']);
    expect(Subscriber::where('email_hash', Subscriber::hash('kim@reader.test'))->sole())
        ->status->toBe(Subscriber::UNSUBSCRIBED)->email->toBeNull();
});

it('shows the newsletter pages to marketing and the list to support, not to content', function () {
    $newsletter = Newsletter::factory()->create();

    $this->actingAs(newsletterStaff(Role::Marketing))->get(NewsletterResource::getUrl('view', ['record' => $newsletter]))->assertOk()->assertSee('Send me a test');
    $this->actingAs(newsletterStaff(Role::Support))->get(SubscriberResource::getUrl())->assertOk();
    $this->actingAs(newsletterStaff(Role::Support))->get(NewsletterResource::getUrl())->assertForbidden();
    $this->actingAs(newsletterStaff(Role::Content))->get(SubscriberResource::getUrl())->assertForbidden();
});
