<?php

use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Filament\Resources\BankStatements\BankStatementResource;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Models\AutomationEvent;
use App\Models\BankStatement;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Services\Automation\AutomationTokens;
use App\Services\Invoicing\InvoiceIssuer;
use App\Services\Payments\BankStatementImport;
use App\Services\Payments\BankStatementUpload;
use App\Services\Privacy\RetentionPruner;
use Database\Seeders\ProductSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

const KBC_HEADER = 'Rekeningnummer;Datum;Bedrag;Munt;Naam tegenpartij;Rekening tegenpartij;Vrije mededeling;Saldo';

beforeEach(function () {
    // The bank lines are booked on 10/12/2026 (kbcCsv). The invoices must be older than that, or the matcher
    // rightly never suggests them: a payment cannot be for an invoice that did not exist yet.
    Carbon::setTestNow('2026-12-08 10:00');
    Storage::fake('local');
    Mail::fake();
    $this->seed([RoleSeeder::class, ProductSeeder::class]);
    config(['app.url' => 'http://loopcast.ddev.site']);
    $this->finance = User::factory()->withTwoFactor()->create()->assignRole(Role::Finance->value);

    // Two customers who chose bank transfer: an order waiting for payment, with its invoice.
    $this->invoices = collect(['Nora Fixture', 'Jan Peeters'])->map(function (string $name, int $i) {
        $customer = Customer::factory()->create(['name' => $name, 'email' => "buyer{$i}@fixture.test", 'country_code' => 'BE', 'vat_number' => null, 'company' => null]);
        $order = Order::factory()->create(['customer_id' => $customer->id, 'product_id' => Product::where('code', 'yearly')->value('id'), 'status' => OrderStatus::AwaitingPayment]);

        return app(InvoiceIssuer::class)->forOrder($order);
    });
});

afterEach(function () {
    Carbon::setTestNow();
});

/** A KBC export with the given lines: [amount, name, message]. */
function kbcCsv(array $lines, string $account = 'BE68 0000 0000 0000'): string
{
    $balance = 1000000;
    $rows = [KBC_HEADER];
    foreach ($lines as [$cents, $name, $message]) {
        $balance += $cents;
        $rows[] = implode(';', [$account, '10/12/2026', number_format($cents / 100, 2, ',', ''), 'EUR', $name, 'BE00 1111 2222 3333', $message, number_format($balance / 100, 2, ',', '')]);
    }

    return implode("\r\n", $rows)."\r\n";
}

function uploadCsv(string $csv, string $name = 'KBC export.csv'): BankStatement
{
    $path = 'bank-statements/incoming/'.Str::random(8).'.csv';
    Storage::disk('local')->put($path, $csv);

    return app(BankStatementUpload::class)->store($path, $name, test()->finance);
}

function bankToken(string $workflow = 'bank'): string
{
    return app(AutomationTokens::class)->issue($workflow)->plainTextToken;
}

function importViaApi(BankStatement $statement): TestResponse
{
    $event = AutomationEvent::where('type', 'bank.uploaded')->where('subject_id', $statement->id)->latest('id')->firstOrFail();

    return test()->withToken(bankToken())->postJson('/api/bank/imports', ['event' => $event->uuid]);
}

it('stores an uploaded statement privately and tells n8n with an event', function () {
    $statement = uploadCsv(kbcCsv([[18029, 'Nora Fixture', 'x']]));

    expect($statement->status)->toBe(BankStatement::UPLOADED)
        ->and($statement->file_name)->toBe('KBC export.csv')
        ->and($statement->uploaded_by)->toBe($this->finance->id)
        ->and(Storage::disk('local')->exists($statement->path))->toBeTrue()
        ->and($statement->path)->toStartWith('bank-statements/')
        ->and(AutomationEvent::where('type', 'bank.uploaded')->where('subject_id', $statement->id)->count())->toBe(1);
});

it('refuses a file that is not a KBC export of the business account, or was uploaded before, and keeps nothing', function (string $csv, string $message) {
    if ($message === 'already uploaded') {
        uploadCsv($csv);
    }
    $path = 'bank-statements/incoming/wrong.csv';
    Storage::disk('local')->put($path, $csv);

    expect(fn () => app(BankStatementUpload::class)->store($path, 'wrong.csv', $this->finance))
        ->toThrow(DomainException::class, $message);
    expect(Storage::disk('local')->exists($path))->toBeFalse();
})->with([
    'another file' => ["naam,bedrag\nJan,10\n", 'not a KBC export'],
    'a private account' => [kbcCsv([[18029, 'Nora', 'x']], 'BE11 2222 3333 4444'), 'not from the LoopCasts business account'],
    'only the header' => [KBC_HEADER."\r\n", 'no bank lines'],
    'the same file twice' => [kbcCsv([[18029, 'Nora', 'x']]), 'already uploaded'],
]);

it('imports, matches, completes paid orders and mails finance only counts', function () {
    [$nora, $jan] = $this->invoices;
    $statement = uploadCsv(kbcCsv([
        [$nora->total_cents, 'NORA FIXTURE', $nora->payment_reference],   // reference: matched, order completed
        [$jan->total_cents, 'Jan Peeters', 'loopcasts'],                    // amount + name: a suggestion
        [5000, 'Someone Unknown', 'gift'],                                    // nothing to link
        [-1089, 'Hosting BV', 'hosting december'],                            // a cost
    ]));

    $json = importViaApi($statement)->assertOk()->json();

    expect($json['summary'])->toMatchArray([
        'lines' => 4, 'new' => 3, 'new_cents' => $nora->total_cents + $jan->total_cents + 5000, 'matched' => 1,
        'orders_completed' => 1, 'suggested' => 1, 'unmatched' => 1, 'costs' => 1, 'costs_cents' => 1089, 'known' => 0, 'unreadable' => 0,
    ]);
    expect($nora->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($nora->order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($jan->fresh()->status)->toBe(InvoiceStatus::Open)   // a person confirms amount + name
        ->and(Payment::where('bank_statement_id', $statement->id)->count())->toBe(3)
        ->and($statement->fresh())->status->toBe(BankStatement::DONE)->path->toBeNull();
    expect(Storage::disk('local')->allFiles('bank-statements'))->toBe([]);   // the file is gone, the payments stay

    expect($json['mail']['subject'])->toBe('Bank statement imported: 3 new payments, 2 to check')
        ->and($json['mail']['text'])->toContain('completed an order')->toContain('loopcast.ddev.site/admin/payments');
    expect(json_encode($json))->not->toContain('Nora')->not->toContain('NORA')->not->toContain('Peeters')
        ->not->toContain('Unknown')->not->toContain('BE00 1111');
});

it('is safe to run twice, and skips lines from an earlier, overlapping statement', function () {
    [$nora, $jan] = $this->invoices;
    $first = [[$nora->total_cents, 'Nora Fixture', $nora->payment_reference]];
    $statement = uploadCsv(kbcCsv($first));
    importViaApi($statement)->assertOk();

    // n8n retries: the same result, nothing added
    expect(importViaApi($statement)->assertOk()->json('summary.new'))->toBe(1)
        ->and(Payment::count())->toBe(1);

    // the next export starts with the same line
    $next = uploadCsv(kbcCsv([...$first, [$jan->total_cents, 'Jan Peeters', $jan->payment_reference]]), 'KBC export 2.csv');
    expect(importViaApi($next)->json('summary'))->toMatchArray(['known' => 1, 'new' => 1, 'matched' => 1])
        ->and(Payment::count())->toBe(2);
});

it('marks a failed import, and can send it to n8n again', function () {
    $statement = uploadCsv(kbcCsv([[5000, 'Someone', 'x']]));
    Storage::disk('local')->delete($statement->path);

    expect(fn () => app(BankStatementImport::class)->run($statement))->toThrow(RuntimeException::class, 'file is missing');
    expect($statement->fresh())->status->toBe(BankStatement::FAILED)->error->toContain('file is missing');

    app(BankStatementUpload::class)->retry($statement->fresh());
    expect(AutomationEvent::where('type', 'bank.uploaded')->where('subject_id', $statement->id)->count())->toBe(2);
});

it('imports waiting statements by hand when n8n is down', function () {
    $statement = uploadCsv(kbcCsv([[5000, 'Someone', 'x']]));

    $this->artisan('bank:import')->assertSuccessful();

    expect($statement->fresh()->status)->toBe(BankStatement::DONE);
    $this->artisan('bank:import')->expectsOutput('Nothing to import.')->assertSuccessful();
});

it('only lets the bank token start an import', function () {
    $statement = uploadCsv(kbcCsv([[5000, 'Someone', 'x']]));
    $event = AutomationEvent::where('type', 'bank.uploaded')->sole();

    $this->postJson('/api/bank/imports', ['event' => $event->uuid])->assertUnauthorized();
    $this->withToken(bankToken('billing'))->postJson('/api/bank/imports', ['event' => $event->uuid])->assertForbidden();
    app('auth')->forgetGuards();   // the test app keeps the first token's user between requests
    $this->withToken(bankToken())->postJson('/api/bank/imports', ['event' => (string) Str::uuid()])->assertNotFound();
    expect($statement->fresh()->status)->toBe(BankStatement::UPLOADED);
});

it('lets finance upload in the panel, and shows the statements to payments staff only', function () {
    Livewire::actingAs($this->finance)->test(ListPayments::class)
        ->callAction('uploadStatement', data: ['file' => UploadedFile::fake()->createWithContent('KBC export.csv', kbcCsv([[5000, 'Someone', 'x']]))])
        ->assertHasNoActionErrors()
        ->assertNotified('Bank statement uploaded');
    expect(BankStatement::sole()->file_name)->toBe('KBC export.csv');

    $this->actingAs($this->finance)->get(BankStatementResource::getUrl('index'))->assertOk()->assertSee('KBC export.csv');
    $support = User::factory()->withTwoFactor()->create()->assignRole(Role::Support->value);
    $this->actingAs($support)->get(BankStatementResource::getUrl('index'))->assertForbidden();
});

it('deletes a bank file that was never imported after 30 days, and the upload log after a year', function () {
    $waiting = uploadCsv(kbcCsv([[5000, 'Someone', 'x']]));
    $imported = uploadCsv(kbcCsv([[6000, 'Someone Else', 'y']]), 'other.csv');
    app(BankStatementImport::class)->run($imported);

    $this->travel(31)->days();
    expect(app(RetentionPruner::class)->run())->toMatchArray(['bank_files_deleted' => 1, 'bank_statements_deleted' => 0]);
    expect(Storage::disk('local')->allFiles('bank-statements'))->toBe([])
        ->and($waiting->fresh())->status->toBe(BankStatement::FAILED)->error->toContain('30 days');

    $this->travel(1)->years();
    expect(app(RetentionPruner::class)->run()['bank_statements_deleted'])->toBe(2)
        ->and(Payment::count())->toBe(1);   // the payments stay (7 years, with the invoices)
});

it('writes a demo statement that covers every kind of match', function () {
    Invoice::query()->delete();
    foreach (range(1, 5) as $i) {
        $customer = Customer::factory()->create(['name' => "Demo Person {$i}", 'country_code' => 'BE', 'vat_number' => null, 'company' => null]);
        app(InvoiceIssuer::class)->forOrder(Order::factory()->create(['customer_id' => $customer->id, 'product_id' => Product::where('code', 'yearly')->value('id')]));
    }

    $before = glob(storage_path('app/demo/kbc-demo-*.csv')) ?: [];   // a demo file made by hand stays
    $this->artisan('bank:demo-statement', ['--paid' => 3])->assertSuccessful();
    $file = collect(glob(storage_path('app/demo/kbc-demo-*.csv')) ?: [])->diff($before)->last();
    Storage::disk('local')->put('bank-statements/incoming/demo.csv', file_get_contents($file));
    unlink($file);

    $statement = app(BankStatementUpload::class)->store('bank-statements/incoming/demo.csv', 'demo.csv', $this->finance);
    expect(app(BankStatementImport::class)->run($statement)->summary)
        ->toMatchArray(['new' => 6, 'matched' => 3, 'suggested' => 2, 'unmatched' => 1, 'costs' => 1]);
});
