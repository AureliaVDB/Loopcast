<?php

namespace App\Imports;

use App\Imports\Support\ImportReport;
use App\Imports\Support\Normalise;
use App\Imports\Support\SheetReader;
use App\Models\Customer;
use App\Models\Subscriber;
use App\Services\Newsletter\UnsubscribeReplyRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

/**
 * The old newsletter list (Marketing/newsletter list MASTER.xlsx, ~6,200 rows) and the replies that
 * asked to be taken off it (Mail exports/yasmine-inbox ..., 46 .eml files) -> subscribers.
 *
 * The list has no record of consent, so (decided):
 *  - a customer stays subscribed: the existing customer relationship (soft opt-in), with an unsubscribe link in every mail
 *  - anyone else becomes "pending": they get one mail to confirm, and are deleted 30 days after it without a click
 *  - anyone who replied "unsubscribe" is off the list: only the hash of the address is kept, so it never comes back
 *
 * The "sent?" column (an x on about half the rows) is ignored: it was Yasmine's progress marker for the BCC batches.
 * No mail is sent here. Idempotent: an address whose hash is already known is skipped.
 */
final class SubscriberImporter
{
    /** @var array<string, true> */
    private array $seen = [];

    public function __construct(
        private ImportReport $report,
        private CarbonImmutable $snapshot,
        private UnsubscribeReplyRules $rules = new UnsubscribeReplyRules,
    ) {}

    public function run(string $dir): void
    {
        $offList = $this->replies($dir.'/'.config('loopcast.newsletter.legacy_replies'));
        /** @var array<string, int> $customers lower-case e-mail => customer id */
        $customers = Customer::whereNotNull('email')->pluck('id', 'email')
            ->mapWithKeys(fn (int $id, string $email) => [mb_strtolower(trim($email)) => $id])->all();

        foreach (SheetReader::rows($dir.'/'.config('loopcast.newsletter.legacy_list')) as $row) {
            $ref = "row {$row['row']}";
            $email = Normalise::email($row['values']['email'] ?? null);
            if ($email === null) {
                $email = Normalise::repairEmail($row['values']['email'] ?? null);   // "name@@x.com", "name@x,com", spaces
                if ($email === null) {
                    $this->report->note(ImportReport::SKIPPED, 'unreadable e-mail address', $ref);

                    continue;
                }
                $this->report->note(ImportReport::FIXED, 'typing slip in the e-mail address repaired', $ref);
            }
            if (isset($this->seen[$email])) {
                $this->report->note(ImportReport::SKIPPED, 'address twice on the list', $ref);

                continue;
            }
            $this->seen[$email] = true;

            if (Subscriber::where('email_hash', Subscriber::hash($email))->exists()) {
                $this->report->count('already imported');

                continue;
            }

            [$added] = ($row['values']['added'] ?? null) === null ? [null] : Normalise::date($row['values']['added'], (int) $this->snapshot->year, $this->snapshot);
            $base = [
                'email_hash' => Subscriber::hash($email),
                'token' => Subscriber::newToken(),
                'legacy_added_on' => $added?->toDateString(),
                'source' => isset($customers[$email]) ? Subscriber::FROM_IMPORT_CUSTOMER : Subscriber::FROM_IMPORT_RECONFIRM,
            ];

            if (isset($offList[$email])) {
                Subscriber::create($base + [
                    'status' => Subscriber::UNSUBSCRIBED, 'unsubscribed_at' => $offList[$email], 'unsubscribe_reason' => 'reply (old inbox)',
                ]);
                unset($offList[$email]);
                $this->report->count('off the list (replied "unsubscribe")');

                continue;
            }

            $customerId = $customers[$email] ?? null;
            Subscriber::create($base + [
                'email' => $email,
                'first_name' => Normalise::text($row['values']['first name'] ?? null),
                'customer_id' => $customerId,
                'status' => $customerId !== null ? Subscriber::SUBSCRIBED : Subscriber::PENDING,
                'consent_note' => $customerId !== null ? 'existing customer (soft opt-in), from the old list' : null,
            ]);
            $this->report->count($customerId !== null ? 'subscribed (customer)' : 'to confirm (not a customer)');
        }

        // Asked to be removed but not (or no longer) on the list: keep the hash, so a later import never adds them.
        foreach ($offList as $email => $date) {
            if (Subscriber::where('email_hash', Subscriber::hash($email))->exists()) {
                continue;
            }
            Subscriber::create([
                'email_hash' => Subscriber::hash($email), 'token' => Subscriber::newToken(), 'source' => Subscriber::FROM_IMPORT_RECONFIRM,
                'status' => Subscriber::UNSUBSCRIBED, 'unsubscribed_at' => $date, 'unsubscribe_reason' => 'reply (old inbox)',
            ]);
            $this->report->count('off the list (replied, was not on the list)');
        }
    }

    /**
     * The sender of every reply that asks to be taken off the list, with the date of the reply.
     *
     * @return array<string, Carbon>
     */
    private function replies(string $folder): array
    {
        $off = [];
        foreach (glob($folder.'/*.eml') ?: [] as $file) {
            $name = basename($file);
            [$headers, $body] = self::parse((string) file_get_contents($file));
            $from = preg_match('/<([^<>\s]+@[^<>\s]+)>/', $headers['from'] ?? '', $m) === 1 ? $m[1] : ($headers['from'] ?? '');
            $email = Normalise::email($from);
            if ($email === null) {
                $this->report->note(ImportReport::REVIEW, 'reply without a readable sender', $name);

                continue;
            }
            if (! $this->rules->wantsOff($body)) {
                $this->report->note(ImportReport::REVIEW, 'reply that does not clearly ask to unsubscribe: read it', $name);

                continue;
            }
            $date = isset($headers['date']) ? rescue(fn () => Carbon::parse($headers['date']), null, false) : null;
            $off[$email] = $date ?? Carbon::parse($this->snapshot);
        }
        $this->report->count('unsubscribe replies read', count($off));

        return $off;
    }

    /**
     * A plain-text .eml: headers (lower-case names, folded lines joined) and the decoded body.
     *
     * @return array{0: array<string, string>, 1: string}
     */
    private static function parse(string $raw): array
    {
        $raw = str_replace("\r\n", "\n", $raw);
        [$head, $body] = array_pad(explode("\n\n", $raw, 2), 2, '');
        $headers = [];
        foreach (explode("\n", (string) preg_replace('/\n[ \t]+/', ' ', $head)) as $line) {
            if (str_contains($line, ':')) {
                [$key, $value] = explode(':', $line, 2);
                $headers[strtolower(trim($key))] = trim($value);
            }
        }
        if (str_contains(strtolower($headers['content-transfer-encoding'] ?? ''), 'quoted-printable')) {
            $body = quoted_printable_decode($body);
        }

        return [$headers, trim($body)];
    }
}
