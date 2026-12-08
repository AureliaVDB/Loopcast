<?php

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\PaymentMatchStatus;
use App\Enums\Role;
use App\Enums\VatScheme;
use App\Filament\Pages\Revenue;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Reports\AccountantExport;
use App\Services\Reports\RevenueReport;
use App\Support\Quarter;
use Database\Seeders\ProductSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Carbon::setTestNow('2026-12-08 10:00');
    Storage::fake('local');
});

afterEach(function () {
    Carbon::setTestNow();
});

/** An invoice of the 2026 series with a fixed number, so the number checks see no false gaps. */
function quarterInvoice(int $sequence, string $date, array $attributes = []): Invoice
{
    return Invoice::factory()->create([
        'sequence' => $sequence,
        'number' => sprintf('2026-%04d', $sequence),
        'issued_on' => $date,
        'due_on' => Carbon::parse($date)->addDays(30)->toDateString(),
        ...$attributes,
    ]);
}

function zipEntries(string $path): array
{
    $zip = new ZipArchive;
    $zip->open(Storage::disk('local')->path($path));
    $entries = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = (string) $zip->getNameIndex($i);
        $entries[$name] = (string) $zip->getFromName($name);
    }
    $zip->close();

    return $entries;
}

it('reads and checks quarters', function () {
    expect(Quarter::parse('2026-q4')->label())->toBe('2026-Q4')
        ->and(Quarter::parse('2026-Q1')->end()->toDateString())->toBe('2026-03-31')
        ->and(Quarter::previous()->label())->toBe('2026-Q3')
        ->and(Quarter::current()->label())->toBe('2026-Q4')
        ->and(fn () => Quarter::parse('2026-Q5'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Quarter::parse('Q4 2026'))->toThrow(InvalidArgumentException::class);
});

it('adds up revenue per month, takes credit notes back out and counts only linked payments as received', function () {
    $october = quarterInvoice(1, '2026-10-05');
    quarterInvoice(2, '2026-11-10', ['vat_scheme' => VatScheme::ReverseCharge, 'vat_rate' => '0.00', 'amount_excl_cents' => 59900, 'vat_cents' => 0, 'total_cents' => 59900]);
    quarterInvoice(3, '2026-11-20', ['type' => InvoiceType::CreditNote, 'credits_invoice_id' => $october->id, 'amount_excl_cents' => -14900, 'vat_cents' => -3129, 'total_cents' => -18029]);
    quarterInvoice(4, '2026-09-30');   // the quarter before: not counted

    Payment::factory()->create(['booked_on' => '2026-10-08', 'invoice_id' => $october->id, 'match_status' => PaymentMatchStatus::Confirmed]);
    Payment::factory()->create(['booked_on' => '2026-10-09', 'match_status' => PaymentMatchStatus::Unmatched]);
    Payment::factory()->create(['booked_on' => '2026-10-10', 'amount_cents' => -1089, 'match_status' => PaymentMatchStatus::Ignored]);   // a cost

    $report = new RevenueReport(Quarter::parse('2026-Q4'));
    $months = $report->months();

    expect($months['October 2026'])->toMatchArray(['invoices' => 1, 'net' => 14900, 'vat' => 3129, 'received' => 18029])
        ->and($months['November 2026'])->toMatchArray(['invoices' => 1, 'invoiced' => 59900, 'credited' => -14900, 'net' => 45000])
        ->and($months['Total 2026-Q4'])->toMatchArray(['invoices' => 2, 'net' => 59900, 'vat' => 0, 'total' => 59900, 'received' => 18029])
        ->and($report->byVatRule()['Belgium 21%'])->toBe(['invoices' => 2, 'net' => 0, 'vat' => 0])
        ->and($report->byVatRule()['EU company, VAT reverse charged'])->toBe(['invoices' => 1, 'net' => 59900, 'vat' => 0]);
});

it('lists numbers used twice or missing, which only the old register has', function () {
    foreach ([28, 29, 29, 31, 33] as $sequence) {
        quarterInvoice($sequence, '2026-01-15', ['is_legacy' => true, 'legacy_ref' => "facturen:{$sequence}-".uniqid()]);
    }
    // The old register dated 0032 in April: out of order, but not missing.
    quarterInvoice(32, '2026-04-02', ['is_legacy' => true, 'legacy_ref' => 'facturen:32']);

    expect((new RevenueReport(Quarter::parse('2026-Q1')))->numberChecks())
        ->toBe(['duplicates' => ['2026-0029'], 'missing' => ['2026-0030']]);
});

it('shows what is still to come in, and the recurring revenue per month', function () {
    $this->seed(ProductSeeder::class);
    quarterInvoice(1, '2026-11-01');                                                    // overdue, € 180,29
    quarterInvoice(2, '2026-12-01');                                                    // open, not due yet
    $partly = quarterInvoice(3, '2026-10-01', ['status' => InvoiceStatus::PartiallyPaid]);
    Payment::factory()->create(['invoice_id' => $partly->id, 'amount_cents' => 15000, 'match_status' => PaymentMatchStatus::Matched]);
    quarterInvoice(4, '2026-10-02', ['status' => InvoiceStatus::Paid]);

    Subscription::factory()->create(['product_id' => Product::where('code', 'monthly')->value('id')]);
    Subscription::factory()->create(['product_id' => Product::where('code', 'yearly')->value('id')]);

    expect(RevenueReport::outstanding())->toBe(['invoices' => 3, 'amount' => 18029 * 2 + 3029, 'overdue_invoices' => 2, 'overdue_amount' => 18029 + 3029])
        ->and(RevenueReport::recurring())->toBe(['subscriptions' => 2, 'per_month' => 1500 + (int) round(14900 / 12)]);
});

it('makes one ZIP with the CSVs, a summary and the PDFs, and logs who made it', function () {
    $customer = Customer::factory()->create();
    quarterInvoice(1, '2026-10-05', ['customer_id' => $customer->id, 'billing_name' => '=HYPERLINK("http://evil.test")', 'billing_company' => 'Acme BV']);
    $credited = quarterInvoice(2, '2026-10-06');
    quarterInvoice(3, '2026-10-07', ['type' => InvoiceType::CreditNote, 'credits_invoice_id' => $credited->id, 'amount_excl_cents' => -14900, 'vat_cents' => -3129, 'total_cents' => -18029]);
    quarterInvoice(7, '2026-10-08', ['series' => 'M26-10', 'number' => 'M26-10-007', 'is_legacy' => true, 'legacy_ref' => 'monthly:7']);
    Payment::factory()->create(['booked_on' => '2026-10-09', 'counterparty_name' => 'Acme BV', 'counterparty_iban' => 'BE00SECRETIBAN']);

    $finance = User::factory()->create();
    $result = app(AccountantExport::class)->build(Quarter::parse('2026-Q4'), $finance);

    expect($result)->toMatchArray(['path' => 'exports/accountant/2026-Q4.zip', 'invoices' => 4, 'pdfs' => 3, 'pdfs_failed' => 0, 'payments' => 1]);

    $zip = zipEntries($result['path']);
    expect(array_keys($zip))->toEqualCanonicalizing(['invoices.csv', 'payments.csv', 'summary.txt', 'pdf/2026-0001.pdf', 'pdf/2026-0002.pdf', 'pdf/2026-0003.pdf'])
        ->and($zip['pdf/2026-0001.pdf'])->toStartWith('%PDF');

    $invoices = $zip['invoices.csv'];
    expect($invoices)->toStartWith("\xEF\xBB\xBFnumber;type;date")
        ->toContain("'=HYPERLINK")                          // never runs as a formula in Excel
        ->toContain('2026-0003;"Credit note";07/10/2026')
        ->toContain(';-149,00;-31,29;-180,29;')               // negative amounts stay numbers
        ->toContain('M26-10-007')->toContain('made in Word');

    expect($zip['payments.csv'])->toContain('09/10/2026;180,29;"Acme BV"')
        ->not->toContain('BE00SECRETIBAN');

    expect($zip['summary.txt'])->toContain('accountant export 2026-Q4')
        ->toContain('not finished yet')
        ->toContain('Invoices and credit notes: 4 (platform 3, old register 1)')
        ->toContain('Numbers used twice: none')
        ->toContain('Old-register invoices were made in Word');

    $log = Activity::where('log_name', 'export')->sole();
    expect($log->causer_id)->toBe($finance->id)
        ->and($log->properties['quarter'])->toBe('2026-Q4');
});

it('lets finance open the revenue page and download the ZIP, and keeps support out', function () {
    $this->seed([RoleSeeder::class, ProductSeeder::class]);
    quarterInvoice(1, '2026-10-05');
    $finance = User::factory()->withTwoFactor()->create()->assignRole(Role::Finance->value);
    $support = User::factory()->create()->assignRole(Role::Support->value);

    $this->actingAs($support)->get(Revenue::getUrl())->assertForbidden();

    $this->actingAs($finance)->get(Revenue::getUrl())->assertOk()
        ->assertSee('Per VAT rule')->assertSee('€ 149,00');

    Livewire::test(Revenue::class)
        ->set('quarter', '2026-Q4')
        ->callAction('export')
        ->assertFileDownloaded('loopcasts-2026-Q4.zip');

    Storage::disk('local')->assertExists('exports/accountant/2026-Q4.zip');
});

it('makes last quarter by default from the command, and refuses a wrong quarter', function () {
    quarterInvoice(1, '2026-08-01');

    $this->artisan('accountant:export')->expectsOutputToContain('2026-Q3: 1 invoices')->assertSuccessful();
    Storage::disk('local')->assertExists('exports/accountant/2026-Q3.zip');

    $this->artisan('accountant:export', ['quarter' => '2026-13'])->assertExitCode(2);
});
