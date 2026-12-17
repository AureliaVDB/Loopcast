<?php

use App\Demo\CustomerSimulator;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\BankStatement;
use App\Models\Course;
use App\Models\Customer;
use App\Models\HelpQuestion;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Models\SubscriptionSeat;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Ai\AiClient;
use App\Services\Ai\FakeAiClient;
use App\Services\Reports\EvaluationReport;
use Database\Seeders\ProductSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Sleep;
use Symfony\Component\Mime\Email;

beforeEach(function () {
    $this->seed([RoleSeeder::class, ProductSeeder::class]);
    Http::fake();   // the outbox would call n8n
    Sleep::fake();
    mt_srand(42);
    Course::factory()->create(['title' => 'Webhooks from zero']);

    $user = User::factory()->create(['email' => 'lien@customer.test', 'name' => 'Lien Maes'])->assignRole(Role::Customer->value);
    $this->customer = Customer::factory()->create(['user_id' => $user->id, 'email' => 'lien@customer.test', 'name' => 'Lien Maes', 'country_code' => 'BE']);
});

afterEach(fn () => mt_srand());

function simulator(): CustomerSimulator
{
    return app(CustomerSimulator::class);
}

/** @return list<Email> what the simulator sent to the support mailbox (array mailer) */
function supportMails(): array
{
    return collect(Mail::mailer()->getSymfonyTransport()->messages())
        ->map(fn ($sent) => $sent->getOriginalMessage())
        ->filter(fn ($m) => $m->getTo()[0]->getAddress() === config('loopcast.support_email'))
        ->values()->all();
}

it('places orders through the checkout and the demo payment, marked as simulated', function () {
    foreach (range(1, 6) as $i) {
        [$event, $line] = simulator()->tick('order');
        expect($event)->toBe('order')->and($line)->toContain('→ paid');
    }

    expect(Order::count())->toBe(6)
        ->and(Order::where('source', OrderSource::Simulation)->where('status', OrderStatus::Paid)->count())->toBe(6)
        ->and(Invoice::count())->toBe(6);
});

it('mails the support mailbox like a customer, with the simulator\'s Message-ID, sometimes an attack', function () {
    foreach (range(1, 30) as $i) {
        simulator()->tick('support');
    }

    $mails = supportMails();
    expect($mails)->toHaveCount(30);
    foreach ($mails as $mail) {
        expect($mail->getHeaders()->get('Message-ID')->getBodyAsString())->toEndWith('@'.CustomerSimulator::SIMULATED_MAIL_DOMAIN.'>');
    }
    expect(collect($mails)->map(fn ($m) => $m->getFrom()[0]->getAddress())->unique()->all())->toContain('lien@customer.test');
});

it('asks Ask LoopCasts, signs up for the newsletter and changes team seats', function () {
    $team = Subscription::factory()->create(['customer_id' => $this->customer->id, 'product_id' => Product::where('code', 'team')->value('id'), 'seats' => 5]);

    simulator()->tick('ask');
    simulator()->tick('newsletter');
    [, $seatLine] = simulator()->tick('seat');

    expect(HelpQuestion::sole())->source->toBe(HelpQuestion::FROM_RULES)
        ->and(Subscriber::count())->toBe(1)
        ->and($seatLine)->toContain('added')
        ->and(SubscriptionSeat::where('subscription_id', $team->id)->count())->toBe(1);
});

it('pays open invoices with an uploaded bank file, and falls back to a support mail when nothing is open', function () {
    [$event] = simulator()->tick('bank');
    expect($event)->toBe('support')->and(BankStatement::count())->toBe(0);

    config(['loopcast.company.iban' => 'BE68 0000 0000 0000']);
    Invoice::factory()->create(['customer_id' => $this->customer->id, 'is_legacy' => false, 'payment_reference' => '+++123/4567/89002+++', 'billing_name' => 'Lien Maes']);

    [$event, $line] = simulator()->tick('bank');
    expect($event)->toBe('bank')->and($line)->toContain('bank file uploaded')
        ->and(BankStatement::sole())->status->toBe(BankStatement::UPLOADED)
        ->file_name->toStartWith('kbc-simulated-');
});

it('runs a burst from the command, and refuses with the AI on or outside a local copy', function () {
    $this->artisan('demo:simulate', ['--events' => 4, '--every' => 0, '--only' => 'order'])
        ->expectsOutputToContain('Done: 4 events (order 4)')->assertSuccessful();

    config(['loopcast.ai_driver' => 'claude']);
    $this->artisan('demo:simulate', ['--events' => 1])->expectsOutputToContain('AI_DRIVER=fake')->assertFailed();

    config(['loopcast.ai_driver' => 'fake']);
    app()->detectEnvironment(fn () => 'production');
    $this->artisan('demo:simulate', ['--events' => 1])->assertFailed();
    expect(Order::count())->toBe(4);
});

it('lets Claude write the customers\' mails and questions with --real-ai, and falls back to the fixed texts', function () {
    /** @var FakeAiClient $ai */
    $ai = app(AiClient::class);
    $ai->respondWith(...array_fill(0, 3, "Subject: Facture avec numéro de TVA\n\nBonjour, pouvez-vous ajouter notre numéro de TVA ? Merci, Lien"));

    $sim = simulator()->withRealAi();
    foreach (range(1, 3) as $i) {
        $sim->tick('support');
    }

    expect(collect(supportMails())->map(fn ($m) => $m->getSubject())->all())->toContain('Facture avec numéro de TVA')
        ->and(collect($ai->prompts)->pluck('purpose')->unique()->all())->toBe(['sim-customer-mail']);

    [, $line] = simulator()->withRealAi()->tick('support');   // the fake has no answers left: fixed text
    expect($line)->not->toContain('written by AI');
});

it('runs --real-ai only with the Claude driver, and plain runs only with the fake one', function () {
    $this->artisan('demo:simulate', ['--events' => 1, '--real-ai' => true])
        ->expectsOutputToContain('--real-ai needs AI_DRIVER=claude')->assertFailed();

    config(['loopcast.ai_driver' => 'claude']);
    $this->artisan('demo:simulate', ['--events' => 1])->expectsOutputToContain('add --real-ai')->assertFailed();
    expect(Order::count() + Ticket::count())->toBe(0);
});

it('keeps simulated orders and tickets out of the evaluation figures', function () {
    simulator()->tick('order');
    Order::factory()->create(['source' => OrderSource::Webshop, 'status' => OrderStatus::Paid, 'paid_at' => now()]);

    $real = Ticket::factory()->create();
    $real->messages()->create(['direction' => 'in', 'message_id' => 'real-1@customer.test', 'body' => 'password pls', 'sent_at' => now()]);
    $simulated = Ticket::factory()->create();
    $simulated->messages()->create(['direction' => 'in', 'message_id' => 'abc@'.CustomerSimulator::SIMULATED_MAIL_DOMAIN, 'body' => 'password pls', 'sent_at' => now()]);

    $sections = (new EvaluationReport)->sections();
    expect($sections['Orders']['orders: simulation'])->toBe(1)
        ->and($sections['Orders']['paid'])->toBe(1)
        ->and($sections['Support: platform tickets']['mails (tickets)'])->toBe(1)
        ->and($sections['Support: simulated customers (demo:simulate)']['mails (tickets)'])->toBe(1);
});
