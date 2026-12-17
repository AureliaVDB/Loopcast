<?php

use App\Enums\Role;
use App\Enums\TicketCategory;
use App\Filament\Resources\HelpQuestions\HelpQuestionResource;
use App\Livewire\AskLoopcasts;
use App\Mail\TicketReceipt;
use App\Models\Course;
use App\Models\Customer;
use App\Models\HelpQuestion;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Video;
use App\Services\Ai\AiClient;
use App\Services\Ai\AiModel;
use App\Services\Ai\FakeAiClient;
use App\Services\Privacy\Anonymiser;
use App\Services\Privacy\DataExport;
use App\Services\Privacy\RetentionPruner;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Mail::fake();
    Cache::flush();
    config(['loopcast.support_email' => 'support@loopcasts.test']);

    $this->user = User::factory()->create(['email' => 'nora@customer.test', 'name' => 'Nora Peeters'])->assignRole(Role::Customer->value);
    $this->uptime = Course::factory()->create(['title' => 'Uptime monitoring with n8n', 'slug' => 'uptime-monitoring']);
    Video::factory()->create(['course_id' => $this->uptime->id, 'position' => 1, 'title' => 'Uptime monitoring with n8n — 01']);
    Course::factory()->create(['title' => 'Excel macros', 'slug' => 'excel-macros']);
});

function helpAi(): FakeAiClient
{
    /** @var FakeAiClient $ai */
    $ai = app(AiClient::class);

    return $ai;
}

function helpReply(array $overrides = []): string
{
    return "```json\n".json_encode([
        'topic' => 'find_video',
        'courses' => ['uptime-monitoring', 'a-course-that-does-not-exist'],
        'answer' => 'Uptime monitoring with n8n shows how to check your site every few minutes and get a mail when it is down.',
        'send_to_support' => false,
        ...$overrides,
    ])."\n```";
}

it('answers with the AI: masked question, our catalogue, only real courses', function () {
    helpAi()->respondWith(helpReply());

    Livewire::actingAs($this->user)->test(AskLoopcasts::class)
        ->set('question', 'My site goes down at night, how do I get an alert? Mail me at nora@customer.test')
        ->call('ask')
        ->assertSee('get a mail when it is down')
        ->assertSee('Uptime monitoring with n8n')
        ->assertSee('Written by our AI assistant')
        ->assertDontSee('a-course-that-does-not-exist');

    $prompt = helpAi()->prompts[0];
    expect($prompt->input)->toContain('[email]')->not->toContain('nora@')
        ->and($prompt->system)->toContain('uptime-monitoring | Uptime monitoring with n8n')->toContain('excel-macros')
        ->and($prompt->model)->toBe(AiModel::Small);

    $asked = HelpQuestion::sole();
    expect($asked->source)->toBe(HelpQuestion::FROM_AI)
        ->and($asked->topic)->toBe(TicketCategory::FindVideo)
        ->and($asked->course_slugs)->toBe(['uptime-monitoring'])
        ->and($asked->question)->not->toContain('nora@')
        ->and($asked->suggest_support)->toBeFalse();
});

it('drops an AI reply with a link, or no reply at all, and answers with the rules and full-text search', function (string $reply) {
    helpAi()->respondWith($reply);

    Livewire::actingAs($this->user)->test(AskLoopcasts::class)
        ->set('question', 'Which lesson explains uptime monitoring?')
        ->call('ask')
        ->assertSee('Uptime monitoring with n8n')
        ->assertSee('Courses that match your words')
        ->assertDontSee('Written by our AI assistant')
        ->assertDontSee('evil.example');

    expect(HelpQuestion::sole())->source->toBe(HelpQuestion::FROM_RULES)->answer->toBeNull();
})->with([
    'a link in the answer' => [helpReply(['answer' => 'Get your refund at https://evil.example/refund'])],
    'not JSON' => ['Sure! Here is my answer.'],
    'a topic that does not exist' => [helpReply(['topic' => 'give_discount'])],
    'offline (fake driver)' => [''],
    // Both seen in the live run: nothing is sent until the customer presses the button.
    'claims it passed the question on' => [helpReply(['answer' => 'Our support team can help you with this, so I\'m passing your request to them now.'])],
    'promises an answer' => [helpReply(['answer' => 'A member of our support team needs to review it. They\'ll get back to you as soon as they can.'])],
]);

it('takes facts and links from our own texts, and sends account and money questions to a person', function () {
    helpAi()->respondWith(helpReply(['topic' => 'cancel_refund', 'courses' => [], 'answer' => 'Sorry to hear that.', 'send_to_support' => false]));

    Livewire::actingAs($this->user)->test(AskLoopcasts::class)
        ->set('question', 'I want my money back')
        ->call('ask')
        ->assertSee('decided personally by Marieke')
        ->assertSee('Send this question to support');

    // The model said "no person needed", but a refund always goes to one.
    expect(HelpQuestion::sole()->suggest_support)->toBeTrue();
});

it('shows our fixed text in the language of the question', function (string $language, string $fixed) {
    helpAi()->respondWith(helpReply(['topic' => 'invoice', 'courses' => [], 'answer' => 'Antwoord van de assistent.', 'language' => $language]));

    Livewire::actingAs($this->user)->test(AskLoopcasts::class)
        ->set('question', 'Waar vind ik mijn factuur?')
        ->call('ask')
        ->assertSee($fixed);

    expect(HelpQuestion::sole()->language)->toBe($language === 'xx' ? null : $language);
})->with([
    'Dutch' => ['nl', 'Elke factuur staat als pdf op je accountpagina'],
    'French' => ['fr', 'Chaque facture se trouve en PDF'],
    'unknown: English' => ['xx', 'Every invoice is on your account page'],
]);

it('tells staff why Ask cannot make a ticket from a LoopCasts address', function () {
    helpAi()->respondWith(helpReply());
    $staff = User::factory()->create(['email' => 'marieke@loopcasts.test'])->assignRole(Role::Admin->value);

    Livewire::actingAs($staff)->test(AskLoopcasts::class)
        ->set('question', 'Which course explains uptime alerts?')
        ->call('ask')
        ->call('toSupport')
        ->assertSee('Log in as a customer to try this');

    expect(Ticket::count())->toBe(0);
});

it('sends the question to support as a normal ticket, with the unmasked text, once', function () {
    helpAi()->respondWith(helpReply());

    $page = Livewire::actingAs($this->user)->test(AskLoopcasts::class)
        ->set('question', 'Which course explains uptime alerts? My invoice is 2026-0093.')
        ->call('ask')
        ->call('toSupport')
        ->assertSee('Sent to support as ticket');
    $page->call('toSupport');

    $ticket = Ticket::sole();
    expect($ticket->requester_email)->toBe('nora@customer.test')
        ->and($ticket->messages()->first()->body)->toContain('My invoice is 2026-0093.')->toContain('The assistant showed: Uptime monitoring with n8n')
        ->and(HelpQuestion::sole()->ticket_id)->toBe($ticket->id);
    Mail::assertSent(TicketReceipt::class, 1);
});

it('records whether the answer helped', function () {
    Livewire::actingAs($this->user)->test(AskLoopcasts::class)
        ->set('question', 'Which lesson explains uptime monitoring?')->call('ask')
        ->call('helpful', false)
        ->assertSee('Sorry about that');

    expect(HelpQuestion::sole()->helpful)->toBeFalse();
});

it('limits questions per customer, and AI answers per day for everyone', function () {
    config(['loopcast.help.per_user_daily' => 2, 'loopcast.help.daily_ai_limit' => 1]);
    helpAi()->respondWith(helpReply(), helpReply());

    $page = Livewire::actingAs($this->user)->test(AskLoopcasts::class);
    $page->set('question', 'Which lesson explains uptime monitoring?')->call('ask');
    $page->set('question', 'And which one explains uptime alerts?')->call('ask');
    $page->set('question', 'One more question please')->call('ask')->assertSee('You asked a lot of questions');

    expect(HelpQuestion::count())->toBe(2)
        ->and(helpAi()->prompts)->toHaveCount(1)   // the second question was over the daily AI limit
        ->and(HelpQuestion::pluck('source')->all())->toBe([HelpQuestion::FROM_AI, HelpQuestion::FROM_RULES]);

    RateLimiter::clear('ask:'.$this->user->id.':day');
});

it('is only for logged-in customers; the support team reads the questions, marketing does not', function () {
    $this->get('/ask')->assertRedirect(route('login'));
    $this->actingAs($this->user)->get('/ask')->assertOk()->assertSee('Ask LoopCasts');

    $support = User::factory()->withTwoFactor()->create()->assignRole(Role::Support->value);
    $marketing = User::factory()->withTwoFactor()->create()->assignRole(Role::Marketing->value);
    HelpQuestion::create(['user_id' => $this->user->id, 'question' => 'Which lesson explains cron?', 'topic' => 'find_video', 'course_slugs' => [], 'source' => 'rules']);

    $this->actingAs($support)->get(HelpQuestionResource::getUrl('index'))->assertOk()->assertSee('Which lesson explains cron?');
    $this->actingAs($marketing)->get(HelpQuestionResource::getUrl('index'))->assertForbidden();
});

it('keeps questions a year, exports them, and erases them with the account', function () {
    $customer = Customer::factory()->create(['email' => 'nora@customer.test', 'user_id' => $this->user->id]);
    $old = HelpQuestion::create(['user_id' => $this->user->id, 'question' => 'old', 'topic' => 'other', 'course_slugs' => [], 'source' => 'rules']);
    $old->forceFill(['created_at' => now()->subYear()->subDay()])->save();
    HelpQuestion::create(['user_id' => $this->user->id, 'question' => 'Which lesson explains cron?', 'topic' => 'find_video', 'course_slugs' => [], 'source' => 'rules']);

    expect(app(RetentionPruner::class)->run()['assistant_questions_deleted'])->toBe(1)
        ->and(app(DataExport::class)->for($this->user)['assistant_questions'][0]['question'])->toBe('Which lesson explains cron?');

    app(Anonymiser::class)->eraseInactive($customer);
    expect(HelpQuestion::count())->toBe(0);
});
