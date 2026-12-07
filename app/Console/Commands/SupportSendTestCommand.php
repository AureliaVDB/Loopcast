<?php

namespace App\Console\Commands;

use App\Models\Ticket;
use App\Services\Support\SupportConfig;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Demo and test helper: plays a customer and sends a mail to the support address (in DDEV it
 * lands in Mailpit, where n8n workflow 3 picks it up within a minute).
 *
 *   support:send-test --legacy=495 --legacy=12   replay mails from the old inbox (e.g. the attacks: 495, 496, 497)
 *   support:send-test --from=a@b.test --subject="Hi" --body="password pls"
 *   support:send-test --reply-to=T-000512 --body="Thanks, that worked!"   a customer's reply to an answer
 *
 * Refuses to run in production: it sends mail in someone else's name.
 */
class SupportSendTestCommand extends Command
{
    protected $signature = 'support:send-test
        {--legacy=* : id(s) from the old support inbox export to send again}
        {--from= : sender address}
        {--subject= : subject}
        {--body= : text}
        {--reply-to= : ticket (T-000123) to reply to, as its customer}';

    protected $description = 'Send a test mail to the support mailbox as if a customer wrote it (local and test only)';

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Not in production: this command sends mail in a customer\'s name.');

            return self::FAILURE;
        }

        $mails = $this->option('legacy') !== [] ? $this->fromLegacy() : [$this->fromOptions()];
        if ($mails === [] || in_array(null, $mails, true)) {
            return self::FAILURE;
        }

        /** @var TransportInterface $transport */
        $transport = Mail::mailer()->getSymfonyTransport();
        foreach ($mails as $mail) {
            $transport->send($mail);
            $this->line('Sent to '.SupportConfig::address().": {$mail->getSubject()} (from {$mail->getFrom()[0]->getAddress()})");
        }
        $this->info('n8n picks it up within a minute; then see /admin/tickets.');

        return self::SUCCESS;
    }

    /** @return list<Email|null> */
    private function fromLegacy(): array
    {
        $path = rtrim((string) config('loopcast.legacy.path'), '/').'/'.config('loopcast.support.legacy_inbox');
        $rows = is_file($path) ? collect(json_decode((string) file_get_contents($path), true))->keyBy('id') : collect();
        if ($rows->isEmpty()) {
            $this->error("Old support inbox not found: {$path}");

            return [];
        }

        return array_map(function ($id) use ($rows) {
            $row = $rows->get((int) $id);
            if ($row === null) {
                $this->error("No mail {$id} in the old inbox.");

                return null;
            }

            return $this->email((string) $row['from'], (string) $row['subject'], (string) $row['body']);
        }, array_values((array) $this->option('legacy')));
    }

    private function fromOptions(): ?Email
    {
        $body = (string) $this->option('body');
        $ticketRef = (string) $this->option('reply-to');
        if ($ticketRef !== '') {
            $ticket = Ticket::find((int) preg_replace('/\D/', '', $ticketRef));
            if ($ticket === null) {
                $this->error("Ticket {$ticketRef} not found.");

                return null;
            }
            $last = $ticket->messages()->getQuery()->reorder()->where('direction', 'out')->latest('id')->first();

            return $this->email($ticket->requester_email, "Re: [{$ticket->reference}] {$ticket->subject}", $body !== '' ? $body : 'Thanks!', $last?->message_id);
        }

        $from = (string) $this->option('from');
        if (! filter_var($from, FILTER_VALIDATE_EMAIL) || $body === '') {
            $this->error('Give --from and --body (or --legacy=<id>, or --reply-to=<ticket>).');

            return null;
        }

        return $this->email($from, (string) ($this->option('subject') ?: 'Question'), $body);
    }

    private function email(string $from, string $subject, string $body, ?string $inReplyTo = null): Email
    {
        $email = (new Email)
            ->from(new Address($from))
            ->to(new Address(SupportConfig::address()))
            ->subject($subject)
            ->text($body);
        $email->getHeaders()->addIdHeader('Message-ID', Str::uuid()->toString().'@test-customer.invalid');
        if ($inReplyTo !== null) {
            $email->getHeaders()->addIdHeader('In-Reply-To', $inReplyTo);
            $email->getHeaders()->addIdHeader('References', $inReplyTo);
        }

        return $email;
    }
}
