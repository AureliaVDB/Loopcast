<?php

namespace App\Imports;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Enums\SubscriptionStatus;
use App\Imports\Support\ImportReport;
use App\Imports\Support\LegacyUsersDump;
use App\Imports\Support\Normalise;
use App\Imports\Support\SheetReader;
use App\Imports\Support\Tally;
use App\Models\Course;
use App\Models\CoursePurchase;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Subscription;
use App\Models\SubscriptionSeat;
use App\Models\User;
use App\Support\Countries;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * orders 2025.xlsx + orders 2026.xlsx + the old users table -> customers, orders, logins,
 * subscriptions, team seats and single-course purchases.
 *
 *  - The order sheets say who bought what (billing data). A red row meant "account created" -> paid.
 *  - The users table says who can log in and until when; it is the truth for access.
 *  - Lotte's conflicted copy is NOT imported: rows and seat lists that differ are listed for review.
 *  - Logins that were still active after their end date are imported as expired (decided 2026-12-06).
 */
final class CustomerImporter
{
    public const ORDERS_2025 = 'ADMIN/orders 2025.xlsx';

    public const ORDERS_2026 = 'ADMIN (new)/orders 2026.xlsx';

    public const CONFLICTED_2026 = "ADMIN (new)/orders 2026 (Lotte's conflicted copy 2026-03-12).xlsx";

    public const USERS_SQL = 'Website/users table export 2026-06-30.sql';

    /** Fill colour of a row whose account was created. */
    private const ACCOUNT_CREATED = 'FF5050';

    private const PRODUCTS = [
        'yearly subscription' => 'yearly',
        'monthly subscription' => 'monthly',
        'team licence' => 'team',
        'team license' => 'team',
        'single course' => 'single',
    ];

    /** An e-mail domain shared by this many people is a mail provider, not a company. */
    private const SHARED_DOMAIN_THRESHOLD = 20;

    /** @var Collection<string, Product> */
    private Collection $products;

    /** @var Collection<int, Course> */
    private Collection $courses;

    /** @var array<string, string> e-mail => created|updated|unchanged */
    private array $customerState = [];

    public function __construct(private ImportReport $report, private CarbonImmutable $snapshot) {}

    public function run(string $dir): void
    {
        $this->products = Product::all()->keyBy('code');

        if ($this->products->count() < 4) {
            throw new RuntimeException('Products are missing: run `ddev artisan db:seed` first.');
        }

        $this->courses = Course::all();

        $orders = [
            ...$this->readOrders($dir.'/'.self::ORDERS_2025, 'orders-2025', 2025, CarbonImmutable::create(2025, 12, 31)),
            ...$this->readOrders($dir.'/'.self::ORDERS_2026, 'orders-2026', 2026, $this->snapshot),
        ];
        $orders = $this->dropDuplicates($orders);

        foreach ($orders as $order) {
            $this->importOrder($order);
        }

        foreach ($this->customerState as $state) {
            $this->report->count("customers {$state}");
        }

        $this->compareConflictedCopy($dir.'/'.self::ORDERS_2026, $dir.'/'.self::CONFLICTED_2026);

        $logins = LegacyUsersDump::read($dir.'/'.self::USERS_SQL);
        $this->importLogins($logins);
        $this->importTeams($orders, $logins);
    }

    // ---------------------------------------------------------------- orders

    /**
     * @return list<array<string, mixed>>
     */
    private function readOrders(string $path, string $source, int $year, CarbonImmutable $latest): array
    {
        $out = [];

        foreach (SheetReader::rows($path) as $row) {
            $parsed = $this->parseOrderRow($row, $source, $year, $latest, report: true);

            if ($parsed !== null) {
                $out[] = $parsed;
            }
        }

        return $out;
    }

    /**
     * @param  array{row: int, values: array<string, mixed>, fill: ?string, comments: array<string, string>}  $row
     * @return array<string, mixed>|null
     */
    private function parseOrderRow(array $row, string $source, int $year, CarbonImmutable $latest, bool $report): ?array
    {
        $v = $row['values'];
        $ref = "{$source} row {$row['row']}";
        $note = fn (string $level, string $topic, string $detail = '') => $report ? $this->report->note($level, $topic, $ref, $detail) : null;

        $rawEmail = (string) Normalise::text($v['email'] ?? null);
        $email = Normalise::email($rawEmail);

        if ($email === null) {
            $email = Normalise::repairEmail($rawEmail);

            if ($email === null) {
                $note(ImportReport::SKIPPED, 'unreadable e-mail address', "\"{$rawEmail}\"");

                return null;
            }

            $note(ImportReport::REVIEW, 'e-mail typo repaired (check with the customer)', "\"{$rawEmail}\" -> {$email}");
        } elseif ($email !== $rawEmail) {
            $note(ImportReport::FIXED, 'e-mail trimmed / lower-cased', "\"{$rawEmail}\"");
        }

        $productName = mb_strtolower((string) Normalise::text($v['product'] ?? null));
        $productCode = self::PRODUCTS[$productName] ?? null;

        if ($productCode === null) {
            $note(ImportReport::SKIPPED, 'unknown product', "\"{$productName}\"");

            return null;
        }

        [$date, $dateNote] = Normalise::date($v['date'] ?? null, $year, $latest);

        if ($date === null) {
            $note(ImportReport::SKIPPED, 'unreadable order date', (string) $dateNote);

            return null;
        }

        if ($dateNote !== null) {
            $note(ImportReport::FIXED, 'order date format', $dateNote);
        }

        $rawCountry = Normalise::text($v['country'] ?? null);
        $country = Countries::normalise($rawCountry);

        if ($rawCountry !== null && $country === null) {
            $note(ImportReport::REVIEW, 'unknown country', "\"{$rawCountry}\"");
        } elseif ($country !== null && $rawCountry !== $country) {
            $note(ImportReport::FIXED, 'country written out', "\"{$rawCountry}\" -> {$country}");
        }

        $listPrice = $this->products[$productCode]->price_excl_cents;
        $cents = Normalise::cents($v['price_excl'] ?? null);

        if ($cents === null) {
            $note(ImportReport::REVIEW, 'price missing, list price used', '€'.($listPrice / 100));
            $cents = $listPrice;
        } elseif (! is_int($v['price_excl'] ?? null) && ! is_float($v['price_excl'] ?? null)) {
            $note(ImportReport::FIXED, 'price typed as text', '"'.Normalise::text($v['price_excl']).'"');
        }

        $invoice = Normalise::text($v['invoice_nr'] ?? null);
        $remark = Normalise::text($v['remark'] ?? null);

        return [
            'ref' => $ref,
            'legacy_ref' => "{$source}:row-{$row['row']}",
            'date' => $date,
            'email' => $email,
            'name' => Normalise::text($v['name'] ?? null),
            'company' => Normalise::text($v['company'] ?? null),
            'vat' => Normalise::text($v['vat_number'] ?? null),
            'country' => $country,
            'product' => $productCode,
            'cents' => $cents,
            'invoice' => preg_match('/^\d{4}-\d{4}$/', (string) $invoice) ? $invoice : null,
            'remark' => $remark,
            'account_created' => $row['fill'] === self::ACCOUNT_CREATED,
            'seats_comment' => $row['comments']['name'] ?? null,
        ];
    }

    /**
     * The same person ordering the same product twice within a week, once without an
     * invoice number, is one order typed twice (often "also ordered via newsletter reply").
     *
     * @param  list<array<string, mixed>>  $orders
     * @return list<array<string, mixed>>
     */
    private function dropDuplicates(array $orders): array
    {
        usort($orders, fn ($a, $b) => [$a['date'], $a['legacy_ref']] <=> [$b['date'], $b['legacy_ref']]);
        $last = [];
        $keep = [];

        foreach ($orders as $i => $order) {
            $key = $order['email'].'|'.$order['product'];
            $previous = $last[$key] ?? null;

            if ($previous !== null && $orders[$previous]['date']->diffInDays($order['date']) <= 7) {
                $first = $orders[$previous];

                if ($order['invoice'] === null || $first['invoice'] === null) {
                    $drop = $order['invoice'] === null ? $i : $previous;
                    $kept = $drop === $i ? $first : $order;
                    unset($keep[$drop]);
                    $this->report->note(ImportReport::SKIPPED, 'duplicate order', $orders[$drop]['ref'], "same person and product as {$kept['ref']}");

                    if ($drop === $i) {
                        continue;
                    }
                } else {
                    $this->report->note(ImportReport::REVIEW, 'same product ordered twice in a week, both invoiced', $order['ref'], "also {$first['ref']} ({$first['invoice']} and {$order['invoice']})");
                }
            }

            $last[$key] = $i;
            $keep[$i] = $order;
        }

        return array_values($keep);
    }

    /** @param array<string, mixed> $o */
    private function importOrder(array $o): void
    {
        $customer = $this->customer($o);
        $course = $o['product'] === 'single' ? $this->courseFromRemark($o['remark'], $o['ref']) : null;
        [$discountCode, $discountNote] = $this->discount((string) $o['remark']);

        if ($discountNote !== null) {
            $this->report->note(ImportReport::REVIEW, 'discount code mentioned, amount unknown', $o['ref'], $discountNote);
        }

        $order = Order::updateOrCreate(['legacy_ref' => $o['legacy_ref']], [
            'customer_id' => $customer->id,
            'product_id' => $this->products[$o['product']]->id,
            'course_id' => $course?->id,
            'status' => match (true) {
                $o['account_created'] => OrderStatus::Paid,
                $o['invoice'] !== null => OrderStatus::AwaitingPayment,
                default => OrderStatus::Pending,
            },
            'source' => OrderSource::LegacyImport,
            'ordered_at' => $o['date'],
            'price_excl_cents' => $o['cents'],
            'discount_code' => $discountCode,
            'legacy_invoice_number' => $o['invoice'],
            'remark' => $o['remark'],
        ]);
        Tally::record($this->report, 'orders', $order);

        if (! $o['account_created'] && $o['invoice'] === null) {
            $this->report->note(ImportReport::REVIEW, 'order never invoiced', $o['ref'], (string) $o['remark']);
        }

        if ($course !== null) {
            CoursePurchase::firstOrCreate(['customer_id' => $customer->id, 'course_id' => $course->id], ['order_id' => $order->id]);
        }
    }

    /** @param array<string, mixed> $o */
    private function customer(array $o): Customer
    {
        $customer = Customer::firstOrNew(['email' => $o['email']]);

        // Later rows win: the sheets are processed oldest first.
        foreach (['name' => 'name', 'company' => 'company', 'vat_number' => 'vat', 'country_code' => 'country'] as $field => $key) {
            if ($o[$key] !== null) {
                $customer->{$field} = $o[$key];
            }
        }

        if (preg_match('/PO(?: number)?\s*([\w-]*\d[\w-]*)/i', (string) $o['remark'], $m)) {
            $customer->po_number = $m[1];
        }

        $this->checkVat($customer, $o);
        $isNew = ! $customer->exists;
        $customer->save();

        $state = $isNew ? 'created' : ($customer->wasChanged() ? 'updated' : 'unchanged');
        $previous = $this->customerState[$o['email']] ?? null;
        $this->customerState[$o['email']] = $previous === 'created' ? 'created' : ($previous === 'updated' ? 'updated' : $state);

        return $customer;
    }

    /** @param array<string, mixed> $o */
    private function checkVat(Customer $customer, array $o): void
    {
        if ($o['company'] !== null && $o['vat'] === null && Countries::isEu($o['country'])) {
            $this->report->note(ImportReport::REVIEW, 'EU company without VAT number', $o['ref'], "{$o['company']}".($o['remark'] ? " ({$o['remark']})" : ''));
        }

        $vat = $customer->vat_number;

        if ($vat === null || $o['vat'] === null) {
            return;
        }

        if ($vat !== $o['vat']) {
            $this->report->note(ImportReport::FIXED, 'VAT number formatting', $o['ref'], "\"{$o['vat']}\" -> {$vat}");
        }

        $prefix = substr($vat, 0, 2) === 'EL' ? 'GR' : substr($vat, 0, 2);

        if (! preg_match('/^[A-Z]{2}[0-9A-Z]{8,12}$/', $vat) || ($customer->country_code !== null && $prefix !== $customer->country_code)) {
            $this->report->note(ImportReport::REVIEW, 'VAT number does not look valid (check in VIES)', $o['ref'], "{$vat}, country {$customer->country_code}");
        }
    }

    /**
     * "course: webhooks", "course: shell scripting phoned Marieke" -> the catalogue course whose
     * title starts with the most of the same words.
     */
    private function courseFromRemark(?string $remark, string $ref): ?Course
    {
        if (! preg_match('/course:\s*(.+)$/i', (string) $remark, $m)) {
            $this->report->note(ImportReport::REVIEW, 'single-course order without a course name', $ref, (string) $remark);

            return null;
        }

        $words = preg_split('/\s+/', Normalise::name($m[1])) ?: [];
        $best = null;
        $bestScore = 0;

        foreach ($this->courses as $course) {
            $titleWords = preg_split('/\s+/', Normalise::name($course->title)) ?: [];
            $score = 0;

            while ($score < count($titleWords) && $score < count($words) && $titleWords[$score] === $words[$score]) {
                $score++;
            }

            // more matching words wins; on a tie the shorter title ("n8n basics" over "n8n basics (2026 edition)")
            if ($score > $bestScore || ($score === $bestScore && $score > 0 && strlen($course->title) < strlen($best->title))) {
                [$best, $bestScore] = [$course, $score];
            }
        }

        if ($best === null) {
            $this->report->note(ImportReport::REVIEW, 'single-course order: course not in the catalogue', $ref, $m[1]);
        } elseif (Normalise::name($best->title) !== implode(' ', array_slice($words, 0, $bestScore)) || $bestScore < count($words)) {
            $this->report->note(ImportReport::FIXED, 'course name in remark matched to catalogue title', $ref, "\"{$m[1]}\" -> {$best->title}");
        }

        return $best;
    }

    /** @return array{0: ?string, 1: ?string} discount code and a review note */
    private function discount(string $remark): array
    {
        if (preg_match('/black\s*friday|\bBF\b/i', $remark)) {
            return ['BLACKFRIDAY', "\"{$remark}\": the sheet shows the list price"];
        }

        if (preg_match('/SUMMER26/i', $remark)) {
            return ['SUMMER26', "\"{$remark}\": the sheet shows the list price"];
        }

        return [null, null];
    }

    private function compareConflictedCopy(string $mainPath, string $copyPath): void
    {
        if (! is_file($copyPath)) {
            return;
        }

        $key = fn (array $o) => $o['email'].'|'.$o['product'].'|'.$o['date']->toDateString();
        $main = [];

        foreach (SheetReader::rows($mainPath) as $row) {
            $o = $this->parseOrderRow($row, 'orders-2026', 2026, $this->snapshot, report: false);

            if ($o !== null) {
                $main[$key($o)] = $o;
                $main['row-'.$row['row']] = $o;
            }
        }

        foreach (SheetReader::rows($copyPath) as $row) {
            $ref = "conflicted copy row {$row['row']}";
            $o = $this->parseOrderRow($row, 'conflicted', 2026, $this->snapshot, report: false);

            if ($o === null) {
                $this->report->note(ImportReport::REVIEW, "row only in Lotte's conflicted copy (unreadable, not imported)", $ref, implode(' / ', array_map(fn ($v) => (string) Normalise::text($v), $row['values'])));

                continue;
            }

            $twin = $main[$key($o)] ?? $main['row-'.$row['row']] ?? null;

            if ($twin === null || $twin['email'] !== $o['email']) {
                $this->report->note(ImportReport::REVIEW, "order only in Lotte's conflicted copy (not imported)", $ref, "{$o['date']->toDateString()} {$o['email']} {$o['product']}");

                continue;
            }

            foreach (['date' => 'date', 'country' => 'country', 'cents' => 'price', 'invoice' => 'invoice number', 'seats_comment' => 'seat list'] as $field => $label) {
                $a = $twin[$field] instanceof CarbonImmutable ? $twin[$field]->toDateString() : (string) $twin[$field];
                $b = $o[$field] instanceof CarbonImmutable ? $o[$field]->toDateString() : (string) $o[$field];

                if ($a !== $b) {
                    $this->report->note(ImportReport::REVIEW, "conflicted copy differs: {$label}", "{$twin['ref']} / {$ref}", "main \"{$a}\", copy \"{$b}\"");
                }
            }
        }
    }

    // ---------------------------------------------------------------- logins and access

    /**
     * @param  list<array{id: int, email: string, md5: string, product: ?string, start: ?string, end: ?string, active: bool}>  $logins
     */
    private function importLogins(array $logins): void
    {
        $byEmail = collect($logins)->groupBy(fn ($l) => mb_strtolower(trim($l['email'])));

        foreach ($byEmail as $email => $rows) {
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->report->note(ImportReport::SKIPPED, 'login with an unreadable e-mail', "users id {$rows->first()['id']}", (string) $email);

                continue;
            }

            if ($rows->count() > 1) {
                $this->report->note(ImportReport::FIXED, 'login listed more than once, merged', (string) $email, 'users ids '.$rows->pluck('id')->implode(', '));
            }

            $latest = $rows->sortByDesc('id')->first();
            $customer = Customer::where('email', $email)->first();

            $user = User::updateOrCreate(['email' => $email], [
                'name' => $customer?->name,
                'legacy_password_md5' => $latest['md5'],
            ]);
            Tally::record($this->report, 'logins', $user);

            if (! $user->hasRole(Role::Customer->value)) {
                $user->assignRole(Role::Customer->value);
            }

            foreach ($rows as $login) {
                match ($login['product']) {
                    'yearly', 'monthly' => $this->subscriptionFromLogin($login, $email, $user),
                    'single' => $this->checkSingleCourse($login, $email, $user),
                    'team' => null,   // seats: see importTeams()
                    default => $this->report->note(ImportReport::REVIEW, 'login without a known product', "users id {$login['id']}", (string) $login['product']),
                };
            }
        }

        $this->report->count('logins with an MD5 password (reset needed)', User::whereNotNull('legacy_password_md5')->whereNull('password')->count());
    }

    /** @param array{id: int, email: string, md5: string, product: ?string, start: ?string, end: ?string, active: bool} $login */
    private function subscriptionFromLogin(array $login, string $email, User $user): void
    {
        $ref = "users id {$login['id']}";

        if ($login['start'] === null) {
            $this->report->note(ImportReport::SKIPPED, 'subscription without a start date', $ref, $email);

            return;
        }

        $customer = Customer::firstOrCreate(['email' => $email]);

        if ($customer->wasRecentlyCreated) {
            $this->report->count('customers created from a login only (no order in 2025-2026)');
        }

        if ($customer->user_id === null) {
            $customer->update(['user_id' => $user->id]);
        }

        $product = $this->products[$login['product']];
        $order = Order::where('customer_id', $customer->id)->where('product_id', $product->id)->latest('ordered_at')->first();

        $subscription = Subscription::firstOrNew(['customer_id' => $customer->id, 'product_id' => $product->id, 'starts_on' => $login['start']]);
        $subscription->fill(['order_id' => $order?->id, 'seats' => 1]);

        // Monthly logins had no end date; import:invoices derives a paid-until date from the
        // monthly invoices. A re-run must not wipe that date again.
        if (! ($subscription->exists && $login['end'] === null && $subscription->ends_on !== null)) {
            $subscription->fill(['ends_on' => $login['end'], 'status' => $this->accessStatus($login, $ref)]);
        }

        $subscription->save();
        Tally::record($this->report, 'subscriptions', $subscription);
    }

    /**
     * Status as of the export date. A login that was still switched on after its end date
     * becomes expired: the old site never switched them off.
     *
     * @param  array{active: bool, end: ?string}  $login
     */
    private function accessStatus(array $login, string $ref): SubscriptionStatus
    {
        $end = $login['end'] === null ? null : CarbonImmutable::parse($login['end']);

        if ($end !== null && $end->lt($this->snapshot)) {
            if ($login['active']) {
                $this->report->note(ImportReport::REVIEW, 'login was still active after its end date -> expired', $ref, "ended {$end->toDateString()}, ".$end->diffInDays($this->snapshot, true).' days before the export');
            }

            return SubscriptionStatus::Expired;
        }

        return $login['active'] ? SubscriptionStatus::Active : SubscriptionStatus::Cancelled;
    }

    /** @param array{id: int, email: string} $login */
    private function checkSingleCourse(array $login, string $email, User $user): void
    {
        $customer = Customer::firstOrCreate(['email' => $email]);

        if ($customer->user_id === null) {
            $customer->update(['user_id' => $user->id]);
        }

        if (! $customer->coursePurchases()->exists()) {
            $this->report->note(ImportReport::REVIEW, 'single-course login, but which course is unknown', "users id {$login['id']}", "{$email}: the old site did not store it and there is no 2025-2026 order");
        }
    }

    /**
     * Team licences: one subscription per team order (5 seats, one year). The seat holders are the
     * "team" logins in the users table, linked to the licence by their company e-mail domain.
     * The names in the Excel comments had no e-mail addresses; they are listed for review.
     *
     * @param  list<array<string, mixed>>  $orders
     * @param  list<array{id: int, email: string, md5: string, product: ?string, start: ?string, end: ?string, active: bool}>  $logins
     */
    private function importTeams(array $orders, array $logins): void
    {
        $domain = fn (string $email) => substr((string) strrchr($email, '@'), 1);
        $shared = collect([...array_column($orders, 'email'), ...array_map(fn ($l) => mb_strtolower(trim($l['email'])), $logins)])
            ->unique()->countBy($domain)->filter(fn ($n) => $n >= self::SHARED_DOMAIN_THRESHOLD)->keys()->all();

        /** @var array<string, list<Subscription>> $licencesByDomain */
        $licencesByDomain = [];
        $team = $this->products['team'];

        foreach (array_filter($orders, fn ($o) => $o['product'] === 'team') as $o) {
            $customer = Customer::where('email', $o['email'])->firstOrFail();
            $order = Order::where('legacy_ref', $o['legacy_ref'])->firstOrFail();
            $ends = $o['date']->addYear();

            $licence = Subscription::updateOrCreate(
                ['customer_id' => $customer->id, 'product_id' => $team->id, 'starts_on' => $o['date']->toDateString()],
                [
                    'order_id' => $order->id,
                    'ends_on' => $ends->toDateString(),
                    'seats' => $team->seats,
                    'status' => $ends->lt($this->snapshot) ? SubscriptionStatus::Expired : SubscriptionStatus::Active,
                ],
            );
            Tally::record($this->report, 'team licences', $licence);

            if (in_array($domain($o['email']), $shared, true)) {
                $this->report->note(ImportReport::REVIEW, 'team licence on a shared mail domain: seats cannot be linked automatically', $o['ref'], $o['email']);
            } else {
                $licencesByDomain[$domain($o['email'])][] = $licence;
            }

            if ($o['seats_comment'] !== null) {
                $this->report->note(ImportReport::REVIEW, 'seat names only in an Excel comment (no e-mail addresses)', $o['ref'], $o['seats_comment']);
            }
        }

        // one seat per person: when a team login is listed twice, the latest row counts
        $seatLogins = collect($logins)->where('product', 'team')->sortBy('id')
            ->keyBy(fn ($l) => mb_strtolower(trim($l['email'])));

        foreach ($seatLogins as $email => $login) {
            $this->importSeat($login, $licencesByDomain[$domain((string) $email)] ?? []);
        }

        Subscription::where('product_id', $team->id)->withCount(['seatAssignments as active_seats' => fn ($q) => $q->whereNull('removed_on')])
            ->get()->each(function (Subscription $licence) {
                $active = (int) $licence->getAttribute('active_seats');

                if ($active > $licence->seats) {
                    $this->report->note(ImportReport::REVIEW, 'team licence has more active seats than it paid for', "licence {$licence->id} (customer {$licence->customer_id})", "{$active} of {$licence->seats}");
                }
            });
    }

    /**
     * @param  array{id: int, email: string, product: ?string, start: ?string, end: ?string, active: bool}  $login
     * @param  list<Subscription>  $licences
     */
    private function importSeat(array $login, array $licences): void
    {
        $ref = "users id {$login['id']}";
        $email = mb_strtolower(trim($login['email']));

        if ($licences === [] || $login['start'] === null) {
            $this->report->note(ImportReport::SKIPPED, 'team login whose company has no team order in 2025-2026', $ref, $email);

            return;
        }

        // the licence that covered the seat's start date, else the most recent one
        $start = CarbonImmutable::parse($login['start']);
        $licence = collect($licences)->first(fn (Subscription $s) => $s->starts_on->lte($start) && $s->ends_on?->gte($start))
            ?? collect($licences)->sortByDesc('starts_on')->first();

        $status = $this->accessStatus($login, $ref);
        $user = User::where('email', $email)->first();

        $seat = SubscriptionSeat::updateOrCreate(
            ['subscription_id' => $licence->id, 'email' => $email],
            [
                'user_id' => $user?->id,
                'added_on' => $login['start'],
                'removed_on' => $status === SubscriptionStatus::Active ? null : ($login['end'] ?? $this->snapshot->toDateString()),
            ],
        );
        Tally::record($this->report, 'team seats', $seat);
    }
}
