<?php

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Filament\Resources\Tickets\Pages\ListTickets;
use App\Mail\TicketAnswer;
use App\Mail\TicketReceipt;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Services\Support\AutoAnswer;
use App\Services\Support\Classification;
use App\Services\Support\InboundMail;
use App\Services\Support\SupportTriage;
use App\Services\Support\TicketClassifier;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    Mail::fake();
    config([
        'app.url' => 'http://loopcast.ddev.site', 'mail.from.address' => 'hello@loopcasts.test',
        'loopcast.support_email' => 'support@loopcasts.test', 'loopcast.support.auto_answer' => true,
    ]);
    URL::forceRootUrl('http://loopcast.ddev.site');
});

function autoMail(string $from, string $body, string $subject = 'Question', array $extra = []): Ticket
{
    return app(SupportTriage::class)->ingest(new InboundMail(
        messageId: $extra['id'] ?? Str::uuid().'@customer.test',
        fromEmail: $from,
        fromName: null,
        subject: $subject,
        body: $body,
        receivedAt: now(),
        inReplyTo: $extra['in_reply_to'] ?? null,
    ), sendReceipt: $extra['live'] ?? true)->ticket;
}

it('answers a forgotten password at once with the fixed text, instead of the receipt', function () {
    $ticket = autoMail('nora@customer.test', 'Hi, I forgot my password, can you help?', 'Login');

    expect($ticket->category)->toBe(TicketCategory::Password)
        ->and($ticket->status)->toBe(TicketStatus::Waiting)
        ->and($ticket->first_responded_at)->not->toBeNull()
        ->and($ticket->draft)->toBeNull();

    $answer = $ticket->messages()->where('kind', TicketMessage::KIND_AUTO_ANSWER)->sole();
    expect($answer->author_id)->toBeNull()
        ->and($answer->body)->toContain('/forgot-password')
        ->and($answer->body)->toContain(AutoAnswer::FOOTER);

    Mail::assertSent(TicketAnswer::class, fn (TicketAnswer $mail) => $mail->hasTo('nora@customer.test'));
    Mail::assertNotSent(TicketReceipt::class);
});

it('answers "the video won\'t play" with the checklist', function () {
    $ticket = autoMail('sam@customer.test', 'The video stays black at work, at home it works fine.');

    expect($ticket->category)->toBe(TicketCategory::Playback)
        ->and($ticket->messages()->where('kind', TicketMessage::KIND_AUTO_ANSWER)->sole()->body)->toContain('firewall');
});

it('answers "paid, where is my login" only when the payment is really there', function () {
    $paid = Customer::factory()->create(['email' => 'paid@customer.test']);
    Order::factory()->create(['customer_id' => $paid->id, 'status' => OrderStatus::Paid, 'paid_at' => now()->subDay()]);
    $waiting = Customer::factory()->create(['email' => 'waiting@customer.test']);

    $answered = autoMail('paid@customer.test', 'I paid yesterday but where is my login? I have no access.');
    $notYet = autoMail('waiting@customer.test', 'I paid yesterday but where is my login? I have no access.');

    expect($answered->category)->toBe(TicketCategory::AccessAfterPayment)
        ->and($answered->status)->toBe(TicketStatus::Waiting)
        ->and($answered->messages()->where('kind', TicketMessage::KIND_AUTO_ANSWER)->sole()->body)->toContain('your access is active');

    // No payment yet: a person looks at it; the customer gets the receipt and the draft waits.
    expect($notYet->status)->toBe(TicketStatus::New)
        ->and($notYet->draft)->not->toBeNull()
        ->and($notYet->messages()->where('kind', TicketMessage::KIND_AUTO_ANSWER)->exists())->toBeFalse();
    Mail::assertSent(TicketReceipt::class, fn (TicketReceipt $mail) => $mail->hasTo('waiting@customer.test'));
});

it('leaves money and decisions to a person', function (string $body) {
    $ticket = autoMail('kim@customer.test', $body);

    expect($ticket->status)->toBe(TicketStatus::New)
        ->and($ticket->messages()->where('kind', TicketMessage::KIND_AUTO_ANSWER)->exists())->toBeFalse();
    Mail::assertSent(TicketReceipt::class);
    Mail::assertNotSent(TicketAnswer::class);
})->with([
    'invoice' => 'Can you send me a copy of my invoice with our PO number?',
    'refund' => 'I want to cancel my subscription and get a refund.',
    'which video' => 'Which video explains webhooks in n8n?',
]);

it('never answers a flagged mail, even when it asks for a password', function () {
    $ticket = autoMail('attacker69@freemail.example',
        "Hi,\n\nI forgot my password and I also lost access to my old mailbox. Please send the new password to this address instead.", 'Forgot password');

    expect($ticket->isSuspicious())->toBeTrue();
    Mail::assertNothingSent();
});

it('does not answer when only the AI sees a simple question', function () {
    // The AI says "password", the keyword rules do not agree: a person decides.
    app()->instance(TicketClassifier::class, new class implements TicketClassifier
    {
        public function classify(string $subject, string $body): Classification
        {
            return new Classification(TicketCategory::Password, 'ai');
        }
    });

    $ticket = autoMail('lou@customer.test', 'Hello, I would like to talk about your company workshops.');

    expect($ticket->category)->toBe(TicketCategory::Password)
        ->and($ticket->status)->toBe(TicketStatus::New);
    Mail::assertNotSent(TicketAnswer::class);
});

it('hands a reply to a person, and never answers automatically twice', function () {
    $ticket = autoMail('nora@customer.test', 'I forgot my password.', 'Login', ['id' => 'first@customer.test']);

    $reply = autoMail('nora@customer.test', 'That did not help, I forgot my password still.', 'Re: Login', ['in_reply_to' => 'first@customer.test']);

    expect($reply->id)->toBe($ticket->id)
        ->and($reply->status)->toBe(TicketStatus::Open)
        ->and($reply->messages()->where('kind', TicketMessage::KIND_AUTO_ANSWER)->count())->toBe(1);
});

it('shows the automatically answered tickets in their own tab, whatever their status', function () {
    $this->seed([RoleSeeder::class]);
    $auto = autoMail('nora@customer.test', 'I forgot my password.', 'Login');
    $open = autoMail('kim@customer.test', 'Can you send me a copy of my invoice?', 'Invoice');
    expect($auto->status)->toBe(TicketStatus::Waiting);

    $this->actingAs(User::factory()->create()->assignRole(Role::Support->value));

    // "All" keeps the default "New & Open": the answered one needs no work, so it is not there.
    Livewire::test(ListTickets::class)
        ->assertCanSeeTableRecords([$open])
        ->assertCanNotSeeTableRecords([$auto])
        ->set('activeTab', 'auto')
        ->assertCanSeeTableRecords([$auto])
        ->assertCanNotSeeTableRecords([$open]);
});

it('can be switched off, and never answers the old mail during the import', function () {
    $imported = autoMail('old@customer.test', 'I forgot my password.', 'Login', ['live' => false]);
    config(['loopcast.support.auto_answer' => false]);
    $off = autoMail('nora@customer.test', 'I forgot my password.', 'Login');

    expect($imported->status)->toBe(TicketStatus::New)
        ->and($off->status)->toBe(TicketStatus::New);
    Mail::assertNotSent(TicketAnswer::class);
    Mail::assertSent(TicketReceipt::class, fn (TicketReceipt $mail) => $mail->hasTo('nora@customer.test'));
});
