<?php

use App\Mail\TicketAnswer;
use App\Mail\TicketReceipt;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Services\Support\AutoAnswer;
use App\Services\Support\InboundMail;
use App\Services\Support\MailLanguage;
use App\Services\Support\SupportTriage;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

beforeEach(function () {
    Mail::fake();
    $this->seed(RoleSeeder::class);
    config([
        'app.url' => 'http://loopcast.ddev.site', 'mail.from.address' => 'hello@loopcasts.test',
        'loopcast.support_email' => 'support@loopcasts.test', 'loopcast.support.auto_answer' => true,
    ]);
    URL::forceRootUrl('http://loopcast.ddev.site');
    Customer::factory()->create(['email' => 'nora@customer.test', 'name' => 'Nora Peeters']);
});

function languageMail(string $subject, string $body): Ticket
{
    return app(SupportTriage::class)->ingest(new InboundMail(
        messageId: Str::uuid().'@customer.test', fromEmail: 'nora@customer.test', fromName: null,
        subject: $subject, body: $body, receivedAt: now(),
    ))->ticket;
}

it('recognises the language of a mail, and falls back to English when unsure', function (string $subject, string $body, string $expected) {
    expect(MailLanguage::detect($subject, $body))->toBe($expected);
})->with([
    'English' => ['Forgot password', "Hi,\n\nI forgot my password and cannot log in anymore. Can you help?\n\nThanks", 'en'],
    'Dutch' => ['Wachtwoord vergeten', "Hallo,\n\nIk ben mijn wachtwoord vergeten. Kunnen jullie me helpen?\n\nGroetjes", 'nl'],
    'Dutch, video' => ['Video laadt niet', "Hallo,\n\nDe video blijft laden en speelt niet af. Ik gebruik Chrome.", 'nl'],
    'French' => ['Mot de passe', "Bonjour,\n\nJ'ai oublié mon mot de passe et je ne peux pas me connecter. Merci", 'fr'],
    'too short' => ['help', 'help!!', 'en'],
    'mixed and close' => ['Vraag', 'Hallo, the video', 'en'],
]);

it('sends the receipt in the language of the mail', function () {
    languageMail('Factuur', "Hallo,\n\nIk heb een vraag over mijn factuur van vorige maand. Kunnen jullie dat nakijken?\n\nGroetjes");
    languageMail('Facture', "Bonjour,\n\nJ'ai une question sur ma facture, est-ce que vous pouvez vérifier ? Merci");

    Mail::assertSent(TicketReceipt::class, fn (TicketReceipt $m) => str_contains($m->bodyText(), 'Bedankt voor je mail') && str_contains($m->bodyText(), 'Het LoopCasts-team'));
    Mail::assertSent(TicketReceipt::class, fn (TicketReceipt $m) => str_contains($m->bodyText(), 'Merci pour votre e-mail'));
    expect(Ticket::pluck('language')->all())->toBe(['nl', 'fr']);
});

it('answers a Dutch password mail automatically in Dutch, with a Dutch greeting, sign-off and footer', function () {
    $ticket = languageMail('Wachtwoord vergeten', "Hallo,\n\nIk ben mijn wachtwoord vergeten. Kunnen jullie me helpen?\n\nGroetjes");

    $answer = $ticket->messages()->where('kind', TicketMessage::KIND_AUTO_ANSWER)->sole();
    expect($answer->body)->toStartWith('Dag Nora,')
        ->toContain('Je kunt hier zelf een nieuw wachtwoord kiezen')
        ->toContain(route('password.request'))
        ->toContain('Vriendelijke groeten,')
        ->toContain(AutoAnswer::FOOTERS['nl']);
    Mail::assertSent(TicketAnswer::class);
    Mail::assertNotSent(TicketReceipt::class);
});

it('answers a French video mail in French, and an English one in English', function () {
    $fr = languageMail('Vidéo', "Bonjour,\n\nLa vidéo ne marche pas, elle reste noire au bureau. Merci pour votre aide");
    $en = languageMail('Video does not play', "Hi,\n\nThe videos stay black at the office. At home they work fine. Any idea?");

    expect($fr->messages()->where('kind', TicketMessage::KIND_AUTO_ANSWER)->sole()->body)
        ->toStartWith('Bonjour Nora,')->toContain('pare-feu')->toContain(AutoAnswer::FOOTERS['fr'])
        ->and($en->messages()->where('kind', TicketMessage::KIND_AUTO_ANSWER)->sole()->body)
        ->toStartWith('Hi Nora,')->toContain('firewall')->toContain(AutoAnswer::FOOTER);
});

it('keeps drafts that a person sends in English (the AI draft writes those in the customer\'s language)', function () {
    $ticket = languageMail('Factuur', "Hallo,\n\nKunnen jullie mij een kopie van mijn factuur sturen? Ik heb die nodig voor de boekhouding.");

    expect($ticket->language)->toBe('nl')
        ->and($ticket->draft)->toStartWith('Hi Nora,')
        ->and($ticket->draft)->toContain('Kind regards,');
});
