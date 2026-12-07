<?php

use App\Enums\Role;
use App\Enums\SupportTeam;
use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Filament\Resources\Tickets\Pages\ViewTicket;
use App\Filament\Resources\Tickets\TicketResource;
use App\Mail\TicketAnswer;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Privacy\Anonymiser;
use App\Services\Privacy\DataExport;
use App\Services\Privacy\RetentionPruner;
use App\Services\Support\InboundMail;
use App\Services\Support\SupportTriage;
use Database\Seeders\ProductSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Mail::fake();
    $this->seed([RoleSeeder::class, ProductSeeder::class]);
    config(['mail.from.address' => 'hello@loopcasts.test']);
    $this->support = User::factory()->create(['name' => 'Lotte'])->assignRole(Role::Support->value);
    $this->ticket = app(SupportTriage::class)->ingest(new InboundMail(
        messageId: 'question-1@customer.test',
        fromEmail: 'nora@customer.test',
        fromName: 'Nora',
        subject: 'Login',
        body: 'password pls',
        receivedAt: now()->subHours(3),
    ))->ticket;
});

it('shows tickets to support, finance and admin only', function (Role $role, bool $allowed) {
    $user = User::factory()->withTwoFactor()->create()->assignRole($role->value);

    $response = $this->actingAs($user)->get(TicketResource::getUrl('view', ['record' => $this->ticket]));

    $allowed ? $response->assertOk()->assertSee('password pls') : $response->assertForbidden();
})->with([
    [Role::Support, true], [Role::Finance, true], [Role::Admin, true],
    [Role::Content, false], [Role::Marketing, false], [Role::Developer, false],
]);

it('sends an answer only when a person presses send, threaded to the customer\'s mail', function () {
    $this->actingAs($this->support);
    expect($this->ticket->draft)->not->toBeNull();
    Mail::assertNotSent(TicketAnswer::class);   // the draft alone sends nothing

    Livewire::test(ViewTicket::class, ['record' => $this->ticket->getRouteKey()])
        ->callAction('answer', data: ['body' => "Hi Nora,\n\nUse the forgot-password link.\n\nLotte"])
        ->assertNotified('Answer sent');

    Mail::assertSent(TicketAnswer::class, function (TicketAnswer $mail) {
        return $mail->hasTo('nora@customer.test')
            && $mail->headers()->text['In-Reply-To'] === '<question-1@customer.test>'
            && str_contains($mail->subjectLine(), $this->ticket->reference);
    });

    $ticket = $this->ticket->refresh();
    expect($ticket->status)->toBe(TicketStatus::Waiting)
        ->and($ticket->first_responded_at)->not->toBeNull()
        ->and($ticket->assigned_to)->toBe($this->support->id)
        ->and($ticket->draft)->toBeNull()
        ->and($ticket->messages()->where('kind', 'answer')->value('author_id'))->toBe($this->support->id);
});

it('adds internal notes, moves a ticket to another team and closes it, all in the audit log', function () {
    $this->actingAs($this->support);
    $page = Livewire::test(ViewTicket::class, ['record' => $this->ticket->getRouteKey()]);

    $page->callAction('note', data: ['body' => 'Called her, she is fine.']);
    $page->callAction('recategorise', data: ['category' => TicketCategory::Invoice->value]);
    $page->callAction('close');

    $ticket = $this->ticket->refresh();
    expect($ticket->messages()->where('direction', 'note')->value('body'))->toBe('Called her, she is fine.')
        ->and($ticket->team)->toBe(SupportTeam::Finance)
        ->and($ticket->category_source)->toBe('staff')
        ->and($ticket->status)->toBe(TicketStatus::Closed);
    Mail::assertNotSent(TicketAnswer::class);

    $logged = Activity::where('subject_type', Ticket::class)->where('causer_id', $this->support->id)->get();
    expect($logged)->not->toBeEmpty()
        ->and($logged->pluck('properties')->toJson())->not->toContain('password pls');   // never the mail text
});

it('removes tickets on erasure, includes them in the data export and deletes them 2 years after closing', function () {
    $user = User::factory()->create(['email' => 'nora@customer.test']);
    $customer = Customer::factory()->create(['email' => 'nora@customer.test', 'user_id' => $user->id]);

    expect(app(DataExport::class)->for($user)['support_tickets'][0]['messages'][0]['text'])->toBe('password pls');

    $old = Ticket::factory()->create(['status' => TicketStatus::Closed, 'closed_at' => now()->subYears(2)->subDay()]);
    $recent = Ticket::factory()->create(['status' => TicketStatus::Closed, 'closed_at' => now()->subYear()]);
    expect(app(RetentionPruner::class)->run()['tickets_deleted'])->toBe(1)
        ->and(Ticket::find($old->id))->toBeNull()
        ->and(Ticket::find($recent->id))->not->toBeNull();

    app(Anonymiser::class)->eraseInactive($customer);
    expect(Ticket::where('requester_email', 'nora@customer.test')->exists())->toBeFalse()
        ->and(Ticket::find($this->ticket->id))->toBeNull();
});
