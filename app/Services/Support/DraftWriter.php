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
 *
 * The texts that can go out automatically (AutoAnswer: password, playback, paid-no-login) exist
 * in English, Dutch and French and follow the mail's language (MailLanguage). The others stay
 * English: a person reads them first, and the AI draft writes them in the customer's language.
 */
final class DraftWriter
{
    public const SIGN_OFF = "Kind regards,\nThe LoopCasts team";

    private const SIGN_OFFS = [
        'en' => self::SIGN_OFF,
        'nl' => "Vriendelijke groeten,\nHet LoopCasts-team",
        'fr' => "Cordialement,\nL'équipe LoopCasts",
    ];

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

        $lang = self::language($ticket);
        $body = match ($ticket->category) {
            TicketCategory::Password => $this->password($lang),
            TicketCategory::AccessAfterPayment => $this->access($ticket->customer, $lang),
            TicketCategory::Invoice => $this->invoice($ticket->customer),
            TicketCategory::Playback => $this->playback($lang),
            TicketCategory::FindVideo => $this->findVideo($question),
            TicketCategory::TeamSeats => $this->teamSeats(),
            TicketCategory::CourseRequest => $this->courseRequest(),
            TicketCategory::CancelRefund, TicketCategory::Other => null,
        };

        if ($body === null) {
            return null;
        }

        return [
            'text' => self::greeting($ticket, $lang)."\n\n".trim($body)."\n\n".self::SIGN_OFFS[$lang],
            'source' => 'template:'.$ticket->category->value,
        ];
    }

    /** The language of the fixed text: the mail's, for the texts that exist in it; otherwise English. */
    public static function language(Ticket $ticket): string
    {
        $language = $ticket->language ?? 'en';

        return in_array($ticket->category, AutoAnswer::CATEGORIES, true) && in_array($language, MailLanguage::LANGUAGES, true) ? $language : 'en';
    }

    public static function greeting(Ticket $ticket, string $lang = 'en'): string
    {
        $first = self::firstName($ticket);
        $hello = ['en' => 'Hi', 'nl' => 'Dag', 'fr' => 'Bonjour'][$lang] ?? 'Hi';

        return $first !== null ? "{$hello} {$first}," : "{$hello},";
    }

    public static function firstName(Ticket $ticket): ?string
    {
        $name = $ticket->customer->name ?? $ticket->requester_name;
        $first = Str::of((string) $name)->trim()->before(' ')->toString();

        return $first !== '' && ! str_contains($first, '@') ? $first : null;
    }

    private function password(string $lang): string
    {
        $forgot = route('password.request');

        return match ($lang) {
            'nl' => <<<TXT
                Je kunt hier zelf een nieuw wachtwoord kiezen:
                {$forgot}

                Vul het e-mailadres van je account in en je krijgt een link (60 minuten geldig).
                Voor je veiligheid sturen we nooit wachtwoorden per mail, en de link gaat alleen naar het adres van het account.
                TXT,
            'fr' => <<<TXT
                Vous pouvez choisir vous-même un nouveau mot de passe ici :
                {$forgot}

                Indiquez l'adresse e-mail de votre compte et vous recevrez un lien (valable 60 minutes).
                Pour votre sécurité, nous n'envoyons jamais de mot de passe par e-mail, et le lien est envoyé uniquement à l'adresse du compte.
                TXT,
            default => <<<TXT
                You can choose a new password yourself here:
                {$forgot}

                Fill in the e-mail address of your account and you will get a link (valid for 60 minutes).
                For your safety we never send passwords by mail, and the link only goes to the address on the account.
                TXT,
        };
    }

    private function access(?Customer $customer, string $lang): string
    {
        $login = route('login');
        $forgot = route('password.request');
        if ($customer === null) {
            return match ($lang) {
                'nl' => <<<'TXT'
                    Bedankt voor je bestelling. We vonden geen bestelling voor het adres waarvan je schrijft.
                    Kun je antwoorden met het factuurnummer, of het e-mailadres waarmee je bestelde? Dan kijken we het meteen na.
                    TXT,
                'fr' => <<<'TXT'
                    Merci pour votre commande. Nous n'avons pas trouvé de commande pour l'adresse depuis laquelle vous écrivez.
                    Pouvez-vous répondre avec le numéro de facture, ou l'adresse e-mail utilisée pour la commande ? Nous vérifions tout de suite.
                    TXT,
                default => <<<'TXT'
                    Thanks for your order. We could not find an order for the address you wrote from.
                    Could you reply with the invoice number, or the e-mail address you used to order? Then we check it right away.
                    TXT,
            };
        }

        $paid = self::recentPaidOrder($customer);
        if ($paid !== null && $paid->paid_at !== null) {
            $date = $paid->paid_at->format('d/m/Y');

            return match ($lang) {
                'nl' => <<<TXT
                    Goed nieuws: je betaling kwam binnen op {$date} en je toegang is actief.
                    Log hier in: {$login}
                    Nog nooit een wachtwoord gekozen, of vergeten? Kies er hier een: {$forgot}
                    TXT,
                'fr' => <<<TXT
                    Bonne nouvelle : votre paiement est arrivé le {$date} et votre accès est actif.
                    Connectez-vous ici : {$login}
                    Vous n'avez jamais choisi de mot de passe, ou vous l'avez oublié ? Choisissez-en un ici : {$forgot}
                    TXT,
                default => <<<TXT
                    Good news: your payment arrived on {$date} and your access is active.
                    Log in here: {$login}
                    Never set a password, or forgot it? Choose one here: {$forgot}
                    TXT,
            };
        }

        $open = Invoice::where('customer_id', $customer->id)->where('status', InvoiceStatus::Open)->latest('issued_on')->first();
        if ($open !== null) {
            $amount = number_format($open->total_cents / 100, 2, ',', '.');
            $reference = $open->payment_reference ?? $open->number;

            return match ($lang) {
                'nl' => <<<TXT
                    We hebben de betaling voor factuur {$open->number} (€ {$amount}) nog niet ontvangen.
                    Een overschrijving kan 1 tot 2 werkdagen duren. Gebruik deze betaalreferentie, dan wordt ze automatisch gekoppeld:
                    {$reference}

                    Zodra de betaling binnen is, start je toegang en krijg je een mail met je login. Je hoeft niet opnieuw te schrijven.
                    TXT,
                'fr' => <<<TXT
                    Nous n'avons pas encore reçu le paiement de la facture {$open->number} (€ {$amount}).
                    Un virement peut prendre 1 à 2 jours ouvrables. Utilisez cette référence de paiement pour qu'il soit rapproché automatiquement :
                    {$reference}

                    Dès que le paiement arrive, votre accès commence et vous recevez un e-mail avec votre connexion. Inutile de nous réécrire.
                    TXT,
                default => <<<TXT
                    We have not received the payment for invoice {$open->number} (€ {$amount}) yet.
                    A bank transfer can take 1 to 2 working days. Please use this payment reference, so it is matched automatically:
                    {$reference}

                    As soon as the payment arrives your access starts and you get a mail with your login. No need to write again.
                    TXT,
            };
        }

        return match ($lang) {
            'nl' => <<<TXT
                We hebben je account nagekeken: er is geen onbetaalde factuur. Probeer hier in te loggen: {$login}
                Lukt dat niet, kies dan hier een nieuw wachtwoord: {$forgot}
                Nog steeds geen toegang? Antwoord op deze mail en we bekijken het persoonlijk.
                TXT,
            'fr' => <<<TXT
                Nous avons vérifié votre compte : il n'y a pas de facture impayée. Essayez de vous connecter ici : {$login}
                Si cela ne marche pas, choisissez un nouveau mot de passe ici : {$forgot}
                Toujours pas d'accès ? Répondez à cet e-mail et nous regardons personnellement.
                TXT,
            default => <<<TXT
                We checked your account: there is no unpaid invoice. Try logging in here: {$login}
                If that does not work, choose a new password here: {$forgot}
                Still no access? Reply to this mail and we look at it personally.
                TXT,
        };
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

    private function playback(string $lang): string
    {
        $host = (string) parse_url((string) config('loopcast.video_public_endpoint'), PHP_URL_HOST);

        return match ($lang) {
            'nl' => <<<TXT
                Sorry daarvoor. Blijft de speler grijs of zwart, of blijft hij laden, dan is het bijna altijd een van deze:
                1. Een bedrijfsfirewall of proxy: vraag je IT-team om {$host} toe te laten.
                2. Een adblocker of privacy-extensie: zet die uit voor onze site.
                3. Een oud tabblad: herlaad de pagina of probeer een andere browser.

                Werkt het thuis wel, maar op het werk niet? Dan is het de firewall (1). Lukt het nog steeds niet? Antwoord dan met je browser en een screenshot.
                TXT,
            'fr' => <<<TXT
                Désolés pour ce souci. Quand le lecteur reste gris ou noir, ou charge sans fin, c'est presque toujours l'une de ces causes :
                1. Un pare-feu ou proxy d'entreprise : demandez à votre service IT d'autoriser {$host}.
                2. Un bloqueur de publicités ou une extension de confidentialité : désactivez-le pour notre site.
                3. Un ancien onglet : rechargez la page ou essayez un autre navigateur.

                Ça marche à la maison mais pas au bureau ? C'est le pare-feu (1). Toujours bloqué ? Répondez avec votre navigateur et une capture d'écran.
                TXT,
            default => <<<TXT
                Sorry about that. When the player stays grey, black or keeps loading, it is almost always one of these:
                1. A company firewall or proxy: ask your IT team to allow {$host}.
                2. An ad blocker or privacy extension: turn it off for our site.
                3. An old browser tab: reload the page, or try another browser.

                Works at home but not at work? Then it is the firewall (1). Still stuck? Reply with your browser and a screenshot.
                TXT,
        };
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
