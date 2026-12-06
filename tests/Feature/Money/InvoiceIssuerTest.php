<?php

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\OrderStatus;
use App\Enums\VatScheme;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceSequence;
use App\Models\Order;
use App\Models\Product;
use App\Services\Invoicing\InvoiceIssuer;
use App\Services\Invoicing\InvoiceNumberer;
use App\Services\Invoicing\StructuredReference;
use Carbon\CarbonImmutable;
use Database\Seeders\ProductSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->seed(ProductSeeder::class);
    $this->issuer = app(InvoiceIssuer::class);
    $this->day = CarbonImmutable::parse('2027-01-15');   // its own year series, away from other test data
});

function orderFor(Customer $customer, string $product = 'yearly', array $attributes = []): Order
{
    $product = Product::where('code', $product)->firstOrFail();

    return Order::factory()->create(['customer_id' => $customer->id, 'product_id' => $product->id, 'price_excl_cents' => $product->price_excl_cents, ...$attributes]);
}

it('issues a Belgian invoice with the right number, VAT, reference and snapshot', function () {
    $customer = Customer::factory()->create(['name' => 'Alice Fixture', 'street' => 'Teststraat 1', 'postal_code' => '9000', 'city' => 'Gent', 'po_number' => 'PO-7']);
    $order = orderFor($customer, 'yearly', ['status' => OrderStatus::Pending]);

    $invoice = $this->issuer->forOrder($order, $this->day);

    expect($invoice->number)->toBe('2027-0001')
        ->and($invoice->vat_scheme)->toBe(VatScheme::Domestic)
        ->and([$invoice->amount_excl_cents, $invoice->vat_cents, $invoice->total_cents])->toBe([14900, 3129, 18029])
        ->and($invoice->due_on->toDateString())->toBe('2027-02-14')
        ->and($invoice->status)->toBe(InvoiceStatus::Open)
        ->and(StructuredReference::isValid((string) $invoice->payment_reference))->toBeTrue()
        ->and($invoice->billing_name)->toBe('Alice Fixture')
        ->and($invoice->billing_address)->toBe('Teststraat 1, 9000 Gent')
        ->and($invoice->po_number)->toBe('PO-7');

    // The order now carries the VAT that was decided, and waits for payment.
    expect($order->fresh()->total_cents)->toBe(18029)
        ->and($order->fresh()->status)->toBe(OrderStatus::AwaitingPayment);

    // The invoice keeps its billing data when the customer moves.
    $customer->update(['street' => 'Nieuwe straat 9']);
    expect($invoice->fresh()->billing_address)->toBe('Teststraat 1, 9000 Gent');
});

it('numbers consecutive invoices without gaps', function () {
    $numbers = collect(range(1, 5))->map(fn () => $this->issuer->forOrder(orderFor(Customer::factory()->create()), $this->day)->number);

    expect($numbers->all())->toBe(['2027-0001', '2027-0002', '2027-0003', '2027-0004', '2027-0005']);
});

it('continues after the last imported number', function () {
    InvoiceSequence::create(['series' => '2026', 'last_number' => 283]);   // what import:invoices leaves behind

    $invoice = $this->issuer->forOrder(orderFor(Customer::factory()->create()), CarbonImmutable::parse('2026-12-07'));

    expect($invoice->number)->toBe('2026-0284');
});

it('gives the number back when saving the invoice fails', function () {
    $numberer = app(InvoiceNumberer::class);

    try {
        DB::transaction(function () use ($numberer) {
            $numberer->next('2027');
            throw new RuntimeException('the invoice could not be saved');
        });
    } catch (RuntimeException) {
    }

    expect($this->issuer->forOrder(orderFor(Customer::factory()->create()), $this->day)->number)->toBe('2027-0001');
});

it('issues one invoice per order, even when asked twice (an n8n retry, a double click)', function () {
    $order = orderFor(Customer::factory()->create());

    $first = $this->issuer->forOrder($order, $this->day);
    $second = $this->issuer->forOrder($order, $this->day);

    expect($second->id)->toBe($first->id)
        ->and(Invoice::where('order_id', $order->id)->count())->toBe(1)
        ->and(InvoiceSequence::find('2027')->last_number)->toBe(1);
});

it('reverse charges an EU company that VIES confirms (offline fake)', function () {
    $company = Customer::factory()->euCompany('NL')->create(['vat_number' => 'NL123456789B01']);

    $invoice = $this->issuer->forOrder(orderFor($company, 'team'), $this->day);

    expect($invoice->vat_scheme)->toBe(VatScheme::ReverseCharge)
        ->and([$invoice->amount_excl_cents, $invoice->vat_cents, $invoice->total_cents])->toBe([59900, 0, 59900])
        ->and($invoice->billing_vat_number)->toBe('NL123456789B01')
        ->and($company->fresh()->vat_valid)->toBeTrue();
});

it('charges 21% when VIES rejects the number or does not answer', function (string $vatNumber) {
    $company = Customer::factory()->euCompany('DE')->create(['vat_number' => $vatNumber]);

    $invoice = $this->issuer->forOrder(orderFor($company), $this->day);

    expect($invoice->vat_scheme)->toBe(VatScheme::EuPrivate)->and($invoice->vat_cents)->toBe(3129);
})->with(['rejected' => 'DE123456000', 'VIES down' => 'DE123456999']);

it('charges no VAT outside the EU', function () {
    $invoice = $this->issuer->forOrder(orderFor(Customer::factory()->create(['country_code' => 'US'])), $this->day);

    expect($invoice->vat_scheme)->toBe(VatScheme::Export)->and($invoice->total_cents)->toBe(14900);
});

it('puts monthly subscriptions in the monthly series', function () {
    $invoice = $this->issuer->forOrder(orderFor(Customer::factory()->create(), 'monthly'), $this->day);

    expect($invoice->number)->toBe('M27-01-001')->and($invoice->total_cents)->toBe(1815);
});

it('subtracts the discount before VAT', function () {
    $invoice = $this->issuer->forOrder(orderFor(Customer::factory()->create(), 'yearly', ['discount_code' => 'SUMMER26', 'discount_cents' => 2980]), $this->day);

    expect([$invoice->amount_excl_cents, $invoice->vat_cents, $invoice->total_cents])->toBe([11920, 2503, 14423]);
});

it('marks the invoice paid when the order was already paid (checkout first, invoice second)', function () {
    $paidAt = now()->subMinute();
    $invoice = $this->issuer->forOrder(orderFor(Customer::factory()->create(), 'yearly', ['status' => OrderStatus::Paid, 'paid_at' => $paidAt]), $this->day);

    expect($invoice->status)->toBe(InvoiceStatus::Paid)->and($invoice->paid_at?->timestamp)->toBe($paidAt->timestamp);
});

it('refuses old-sheet orders and cancelled orders, without using a number', function () {
    $legacy = orderFor(Customer::factory()->create(), 'yearly', ['legacy_ref' => 'orders-2026:row-2']);
    $cancelled = orderFor(Customer::factory()->create(), 'yearly', ['status' => OrderStatus::Cancelled]);

    expect(fn () => $this->issuer->forOrder($legacy, $this->day))->toThrow(DomainException::class, 'old order sheet')
        ->and(fn () => $this->issuer->forOrder($cancelled, $this->day))->toThrow(DomainException::class, 'cancelled');

    expect(InvoiceSequence::find('2027')?->last_number ?? 0)->toBe(0);
});

it('cancels an invoice with a credit note that mirrors it', function () {
    $invoice = $this->issuer->forOrder(orderFor(Customer::factory()->create()), $this->day);

    $credit = $this->issuer->creditNote($invoice, $this->day->addDays(3));

    expect($credit->type)->toBe(InvoiceType::CreditNote)
        ->and($credit->number)->toBe('2027-0002')
        ->and($credit->credits_invoice_id)->toBe($invoice->id)
        ->and([$credit->amount_excl_cents, $credit->vat_cents, $credit->total_cents])->toBe([-14900, -3129, -18029])
        ->and($credit->vat_scheme)->toBe($invoice->vat_scheme)
        ->and($credit->payment_reference)->toBeNull()
        ->and($invoice->fresh()->status)->toBe(InvoiceStatus::Credited);

    expect(fn () => $this->issuer->creditNote($invoice->fresh()))->toThrow(DomainException::class, 'already been credited')
        ->and(fn () => $this->issuer->creditNote($credit))->toThrow(DomainException::class, 'not a credit note');
});

it('stores a PDF for each invoice and credit note', function () {
    $invoice = $this->issuer->forOrder(orderFor(Customer::factory()->euCompany('NL')->create(['vat_number' => 'NL123456789B01'])), $this->day);
    $credit = $this->issuer->creditNote($invoice, $this->day);

    foreach ([$invoice->fresh(), $credit->fresh()] as $document) {
        expect($document->pdf_path)->toBe("invoices/2027/{$document->number}.pdf");
        Storage::disk('local')->assertExists($document->pdf_path);
        expect(substr(Storage::disk('local')->get($document->pdf_path), 0, 5))->toBe('%PDF-');
    }
});

it('renders the PDF from the snapshot with the reverse-charge line and the payment reference', function () {
    $invoice = $this->issuer->forOrder(orderFor(Customer::factory()->euCompany('NL')->create(['vat_number' => 'NL123456789B01', 'company' => 'Fixture Labs BV'])), $this->day);

    $html = view('pdf.invoice', [
        'invoice' => $invoice->fresh(), 'company' => config('loopcast.company'), 'description' => 'Yearly subscription',
    ])->render();

    expect($html)->toContain('2027-0001')
        ->toContain('Fixture Labs BV')
        ->toContain('VAT reverse charged')
        ->toContain((string) $invoice->payment_reference)
        ->toContain('LoopCasts BV')
        ->toContain('Fietsstraat 12 bus 2');
});

it('renders missing PDFs on demand', function () {
    $invoice = $this->issuer->forOrder(orderFor(Customer::factory()->create()), $this->day);
    Storage::disk('local')->delete((string) $invoice->fresh()->pdf_path);

    $this->artisan('invoices:render-pdfs')->expectsOutputToContain('1 PDFs rendered, 0 failed')->assertSuccessful();

    Storage::disk('local')->assertExists("invoices/2027/{$invoice->number}.pdf");
});
