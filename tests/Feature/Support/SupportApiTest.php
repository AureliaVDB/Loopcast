<?php

use App\Models\Ticket;
use App\Services\Automation\AutomationTokens;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->seed(RoleSeeder::class);
    config(['app.url' => 'http://loopcast.ddev.site', 'mail.from.address' => 'hello@loopcasts.test']);
    $this->mail = [
        'message_id' => '<abc-123@customer.test>',
        'from' => 'Nora@Customer.test',
        'from_name' => 'Nora',
        'subject' => 'Login',
        'text' => 'password pls',
        'date' => '2026-12-07T10:00:00+01:00',
        'in_reply_to' => null,
        'references' => null,
        'auto_submitted' => null,
    ];
});

function supportToken(string $workflow = 'support'): string
{
    return app(AutomationTokens::class)->issue($workflow)->plainTextToken;
}

it('only accepts mail with the support workflow\'s token', function () {
    $this->postJson('/api/support/inbound', $this->mail)->assertUnauthorized();
    $this->withToken(supportToken('onboarding'))->postJson('/api/support/inbound', $this->mail)->assertForbidden();

    expect(AutomationTokens::WORKFLOWS['support'])->toBe(['tickets:ingest']);
});

it('turns a mail into a ticket once, and answers without customer data', function () {
    $token = supportToken();

    $json = $this->withToken($token)->postJson('/api/support/inbound', $this->mail)->assertCreated()->json();
    expect($json)->toMatchArray(['outcome' => 'created', 'category' => 'password', 'team' => 'support', 'suspicious' => false, 'has_draft' => true])
        ->and(json_encode($json))->not->toContain('customer.test')->not->toContain('Nora');

    $ticket = Ticket::sole();
    expect($ticket->requester_email)->toBe('nora@customer.test')
        ->and($ticket->messages()->where('direction', 'in')->value('message_id'))->toBe('abc-123@customer.test');

    // n8n retries after a timeout: same Message-ID, no second ticket.
    $this->withToken($token)->postJson('/api/support/inbound', $this->mail)->assertOk()->assertJsonPath('outcome', 'duplicate');
    expect(Ticket::count())->toBe(1);
});

it('ignores robots and keeps a sender from moving the deadline', function () {
    $token = supportToken();

    $this->withToken($token)->postJson('/api/support/inbound', [...$this->mail, 'auto_submitted' => 'auto-replied'])
        ->assertOk()->assertJsonPath('outcome', 'ignored');

    $this->withToken($token)->postJson('/api/support/inbound', [...$this->mail, 'message_id' => 'x@y.test', 'date' => now()->addYear()->toIso8601String()])
        ->assertCreated();
    expect(Ticket::sole()->received_at->isFuture())->toBeFalse();
});

it('rejects mail without a sender or Message-ID', function () {
    $this->withToken(supportToken())->postJson('/api/support/inbound', [...$this->mail, 'message_id' => '<>'])->assertUnprocessable();
    $this->withToken(supportToken())->postJson('/api/support/inbound', ['text' => 'hi'])->assertUnprocessable();
});
