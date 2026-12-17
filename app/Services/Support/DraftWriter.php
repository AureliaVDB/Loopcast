<?php

namespace App\Services\Support;

use App\Enums\CourseStatus;
use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\TicketCategory;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\Video;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * A suggested answer for the support team, filled in from the platform's own data (the
 * customer's order, invoices, matching videos), replacing `support answers.docx`.
 * A draft is only a suggestion: it is shown in the panel and nothing is sent until a person
 * presses "Send answer". It never contains a password (the old templates did).
 *
 * No draft for: suspicious mails, cancel/refund (Marieke decides), and "other".
 */
final class DraftWriter
{
    public const SIGN_OFF = "Kind regards,\nThe LoopCasts team";

    private const STOPWORDS = ['about', 'after', 'again', 'also', 'because', 'before', 'could', 'does', 'explain', 'explains',
        'find', 'from', 'have', 'hello', 'here', 'help', 'lesson', 'lessons', 'like', 'marieke', 'part', 'please', 'remember',
        'should', 'some', 'something', 'that', 'thanks', 'there', 'thing', 'think', 'this', 'video', 'videos', 'want', 'what',
        'when', 'where', 'which', 'with', 'would', 'cheers', 'regards', 'kind', 'best', 'course', 'courses', 'cannot', 'back'];

    /** @return array{text: string, source: string}|null */
    public function for(Ticket $ticket, string $question): ?array
    {
        if ($ticket->isSuspicious()) {
            return null;
        }

        $body = match ($ticket->category) {
            TicketCategory::Password => $this->password(),
            TicketCategory::AccessAfterPayment => $this->access($ticket->customer),
            TicketCategory::Invoice => $this->invoice($ticket->customer),
            TicketCategory::Playback => $this->playback(),
            TicketCategory::FindVideo => $this->findVideo($question),
            TicketCategory::TeamSeats => $this->teamSeats(),
            TicketCategory::CourseRequest => $this->courseRequest(),
            TicketCategory::CancelRefund, TicketCategory::Other => null,
        };

        if ($body === null) {
            return null;
        }

        return [
            'text' => self::greeting($ticket)."\n\n".trim($body)."\n\n".self::SIGN_OFF,
            'source' => 'template:'.$ticket->category->value,
        ];
    }

    public static function greeting(Ticket $ticket): string
    {
        $first = self::firstName($ticket);

        return $first !== null ? "Hi {$first}," : 'Hi,';
    }

    public static function firstName(Ticket $ticket): ?string
    {
        $name = $ticket->customer->name ?? $ticket->requester_name;
        $first = Str::of((string) $name)->trim()->before(' ')->toString();

        return $first !== '' && ! str_contains($first, '@') ? $first : null;
    }

    private function password(): string
    {
        $forgot = route('password.request');

        return <<<TXT
            You can choose a new password yourself here:
            {$forgot}

            Fill in the e-mail address of your account and you will get a link (valid for 60 minutes).
            For your safety we never send passwords by mail, and the link only goes to the address on the account.
            TXT;
    }

    private function access(?Customer $customer): string
    {
        $login = route('login');
        $forgot = route('password.request');
        if ($customer === null) {
            return <<<'TXT'
                Thanks for your order. We could not find an order for the address you wrote from.
                Could you reply with the invoice number, or the e-mail address you used to order? Then we check it right away.
                TXT;
        }

        $paid = self::recentPaidOrder($customer);
        if ($paid !== null && $paid->paid_at !== null) {
            return <<<TXT
                Good news: your payment arrived on {$paid->paid_at->format('d/m/Y')} and your access is active.
                Log in here: {$login}
                Never set a password, or forgot it? Choose one here: {$forgot}
                TXT;
        }

        $open = Invoice::where('customer_id', $customer->id)->where('status', InvoiceStatus::Open)->latest('issued_on')->first();
        if ($open !== null) {
            $amount = number_format($open->total_cents / 100, 2, ',', '.');
            $reference = $open->payment_reference ?? $open->number;

            return <<<TXT
                We have not received the payment for invoice {$open->number} (€ {$amount}) yet.
                A bank transfer can take 1 to 2 working days. Please use this payment reference, so it is matched automatically:
                {$reference}

                As soon as the payment arrives your access starts and you get a mail with your login. No need to write again.
                TXT;
        }

        return <<<TXT
            We checked your account: there is no unpaid invoice. Try logging in here: {$login}
            If that does not work, choose a new password here: {$forgot}
            Still no access? Reply to this mail and we look at it personally.
            TXT;
    }

    /** The customer's latest order paid in the last 30 days: "paid, where is my login?" is then answered with "your access works". */
    public static function recentPaidOrder(?Customer $customer): ?Order
    {
        if ($customer === null) {
            return null;
        }

        return Order::where('customer_id', $customer->id)->where('status', OrderStatus::Paid)
            ->where('paid_at', '>', now()->subDays(30))->latest('paid_at')->first();
    }

    private function invoice(?Customer $customer): string
    {
        $account = route('account');
        $invoices = $customer === null ? collect()
            : Invoice::where('customer_id', $customer->id)->latest('issued_on')->limit(3)->get(['number', 'issued_on']);
        $list = $invoices->isEmpty() ? ''
            : 'Your latest invoices: '.$invoices->map(fn (Invoice $i) => "{$i->number} ({$i->issued_on->format('d/m/Y')})")->join(', ').".\n";

        return <<<TXT
            You can download every invoice as a PDF on your account page:
            {$account}
            {$list}
            Is a PO number or VAT number missing? A sent invoice cannot be changed (accounting rules), so our finance team will make a credit note and a new invoice with the right details. Please reply with the number if you have not sent it yet.
            TXT;
    }

    private function playback(): string
    {
        $host = (string) parse_url((string) config('loopcast.video_public_endpoint'), PHP_URL_HOST);

        return <<<TXT
            Sorry about that. When the player stays grey, black or keeps loading, it is almost always one of these:
            1. A company firewall or proxy: ask your IT team to allow {$host}.
            2. An ad blocker or privacy extension: turn it off for our site.
            3. An old browser tab: reload the page, or try another browser.

            Works at home but not at work? Then it is the firewall (1). Still stuck? Reply with your browser and a screenshot.
            TXT;
    }

    private function findVideo(string $question): string
    {
        $videos = $this->matchingVideos($question);
        if ($videos->isEmpty()) {
            return "I could not find it straight away. You can search all lessons here:\n".route('search')."\nIf you tell me a bit more, I will look it up for you.";
        }

        $lines = $videos->map(fn (Video $v) => "- {$v->course->title}, lesson {$v->position}: {$v->title}\n  ".route('watch', [$v->course->slug, $v->position]))->join("\n");

        return "These lessons look like what you are looking for:\n{$lines}";
    }

    /**
     * Postgres full-text search over lesson and course titles. A mail is a sentence, not a
     * search query: "all words must match" would never find anything, and "any word" finds
     * the wrong course ("node" is in many titles). So each lesson scores the number of the
     * question's keywords it matches, at least half of them must match, and the best lesson
     * per course is suggested. No good match = no suggestion (better than a confident wrong one).
     * Lesson titles are thin ("Course — 02") until transcripts are searchable (Phase 2).
     *
     * @return Collection<int, Video>
     */
    public function matchingVideos(string $question, int $limit = 3): Collection
    {
        $words = Str::of(Str::lower($question))->matchAll('/[a-z][a-z0-9\-]{3,}/')
            ->reject(fn (string $w) => in_array($w, self::STOPWORDS, true))
            ->unique()->take(8)->values();
        if ($words->isEmpty()) {
            return collect();
        }
        $needed = min(3, max(1, intdiv($words->count() + 1, 2)));
        $vector = '(videos.search_vector || courses.search_vector)';
        $score = $words->map(fn () => "({$vector} @@ plainto_tsquery('english', ?))::int")->join(' + ');
        $any = $words->join(' or ');

        return Video::query()
            ->join('courses', 'courses.id', '=', 'videos.course_id')
            ->where('courses.status', CourseStatus::Published)
            ->whereRaw("{$vector} @@ websearch_to_tsquery('english', ?)", [$any])
            ->select('videos.*')
            ->selectRaw("{$score} as keyword_hits", $words->all())
            ->orderByDesc('keyword_hits')
            ->orderByRaw("ts_rank({$vector}, websearch_to_tsquery('english', ?)) DESC", [$any])
            ->orderBy('videos.position')
            ->limit(50)
            ->with('course:id,slug,title')
            ->get()
            ->filter(fn (Video $v) => (int) $v->getAttribute('keyword_hits') >= $needed)
            ->unique('course_id')
            ->take($limit)
            ->values();
    }

    private function teamSeats(): string
    {
        $account = route('account');

        return <<<TXT
            As the owner of the team licence you can do this yourself, it takes a minute:
            {$account}
            Under "Team seats" you add a colleague's e-mail address or free a seat. The new colleague gets a mail to set a password.
            TXT;
    }

    private function courseRequest(): string
    {
        return <<<'TXT'
            Thanks for the idea! I passed it on to Marieke, who plans the new courses.
            New lessons go live every Tuesday and Friday; the newsletter tells you when a new course starts.
            TXT;
    }
}
